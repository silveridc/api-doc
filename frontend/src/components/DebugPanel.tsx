import { useMemo, useState } from 'react';
import { Button, Input, JsonViewer, Select, Toast } from '@douyinfe/semi-ui';
import { IconClose, IconPlus, IconSend } from '@douyinfe/semi-icons';
import { api, ApiError } from '../api';
import type { DebugResult, Detail } from '../types';
import { methodsOf, resolveDebugUrl } from '../ui';

interface HeaderRow {
  name: string;
  value: string;
}

interface ParamRow {
  name: string;
  value: string;
  type: string;
  enum: string[];
  desc: string;
}

function parseBody(result: DebugResult | null): { text: string; json: unknown; isJson: boolean } {
  if (!result || typeof result.result !== 'string') {
    return { text: '', json: null, isJson: false };
  }
  try {
    const json = JSON.parse(result.result);
    return { text: JSON.stringify(json, null, 2), json, isJson: true };
  } catch {
    return { text: result.result, json: null, isJson: false };
  }
}

export default function DebugPanel({ detail }: { detail: Detail }) {
  const [url, setUrl] = useState(() => resolveDebugUrl(detail.endpoint.url));
  const [method, setMethod] = useState(() => methodsOf(detail.endpoint.method)[0]);
  const [cookie, setCookie] = useState('');
  const [headers, setHeaders] = useState<HeaderRow[]>(() =>
    detail.headers.map((item) => ({ name: item.name, value: item.default })),
  );
  const [params, setParams] = useState<ParamRow[]>(() =>
    detail.params.map((item) => ({
      name: item.name,
      value: item.default,
      type: item.type,
      enum: item.enum,
      desc: item.desc,
    })),
  );
  const [sending, setSending] = useState(false);
  const [result, setResult] = useState<DebugResult | null>(null);
  const [elapsed, setElapsed] = useState(0);

  const body = useMemo(() => parseBody(result), [result]);

  const methodOptions = useMemo(() => {
    const set = new Set<string>(methodsOf(detail.endpoint.method));
    detail.endpointAlternatives.forEach((alt) => methodsOf(alt.method).forEach((item) => set.add(item)));

    return Array.from(set).map((item) => ({ label: item, value: item }));
  }, [detail]);

  const updateHeader = (index: number, patch: Partial<HeaderRow>) => {
    setHeaders((prev) => prev.map((row, i) => (i === index ? { ...row, ...patch } : row)));
  };

  const updateParam = (index: number, value: string) => {
    setParams((prev) => prev.map((row, i) => (i === index ? { ...row, value } : row)));
  };

  const send = async () => {
    if (url.trim() === '' || sending) {
      return;
    }
    setSending(true);
    const started = performance.now();
    try {
      const form = new URLSearchParams();
      form.set('url', url.trim());
      form.set('method_type', method);
      form.set('cookie', cookie);
      headers.forEach((row) => {
        if (row.name.trim() !== '') {
          form.append(`header[${row.name.trim()}]`, row.value);
        }
      });
      params.forEach((row) => {
        if (row.name.trim() !== '') {
          form.append(row.name.trim(), row.value);
        }
      });
      const res = await api.debug(form);
      setResult(res);
      setElapsed(Math.round(performance.now() - started));
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        Toast.error('登录已过期，请刷新页面重新验证');
      } else {
        Toast.error(e instanceof Error ? e.message : '请求失败');
      }
    } finally {
      setSending(false);
    }
  };

  return (
    <div className="debug">
      <div className="debug-url-row">
        <Select
          className="debug-method"
          value={method}
          optionList={methodOptions}
          onChange={(value) => setMethod(String(value))}
        />
        <Input className="debug-url" value={url} placeholder="请求地址" onChange={setUrl} />
        <Button
          theme="solid"
          type="primary"
          icon={<IconSend />}
          loading={sending}
          disabled={url.trim() === ''}
          onClick={send}
        >
          发送请求
        </Button>
      </div>

      {detail.endpointAlternatives.length > 0 && (
        <div className="debug-alts">
          <span className="debug-label">其他可用路由</span>
          {detail.endpointAlternatives.map((alt) => (
            <button
              type="button"
              key={`${alt.method} ${alt.url}`}
              className="alt-chip"
              onClick={() => {
                setUrl(resolveDebugUrl(alt.url));
                setMethod(methodsOf(alt.method)[0]);
              }}
            >
              {alt.method} {alt.url}
            </button>
          ))}
        </div>
      )}

      <div className="debug-grid">
        <div className="debug-col">
          <div className="debug-col-head">
            <span className="debug-label">请求头</span>
            <Button
              size="small"
              theme="borderless"
              type="tertiary"
              icon={<IconPlus />}
              onClick={() => setHeaders((prev) => [...prev, { name: '', value: '' }])}
            >
              添加
            </Button>
          </div>
          {headers.length === 0 && <div className="debug-empty">无自定义请求头</div>}
          {headers.map((row, index) => (
            <div className="kv-row" key={index}>
              <Input
                size="small"
                className="kv-name"
                value={row.name}
                placeholder="Header 名称"
                onChange={(value) => updateHeader(index, { name: value })}
              />
              <Input
                size="small"
                value={row.value}
                placeholder="值"
                onChange={(value) => updateHeader(index, { value })}
              />
              <Button
                size="small"
                theme="borderless"
                type="tertiary"
                icon={<IconClose />}
                onClick={() => setHeaders((prev) => prev.filter((_, i) => i !== index))}
              />
            </div>
          ))}
          <div className="kv-row">
            <span className="kv-cookie-label">Cookie</span>
            <Input size="small" value={cookie} placeholder="a=1; b=2" onChange={setCookie} />
          </div>
        </div>

        <div className="debug-col">
          <div className="debug-col-head">
            <span className="debug-label">请求参数</span>
            <span className="debug-hint">{params.length} 个</span>
          </div>
          {params.length === 0 && <div className="debug-empty">无请求参数</div>}
          {params.map((row, index) => (
            <div className="param-row" key={row.name}>
              <label className="param-label" title={row.desc}>
                <code>{row.name}</code>
                {row.type !== '' && <span className="param-type">{row.type}</span>}
              </label>
              {row.enum.length > 0 ? (
                <Select
                  size="small"
                  className="param-input"
                  value={row.value}
                  placeholder={row.desc || '请选择'}
                  optionList={[
                    { label: '（空）', value: '' },
                    ...row.enum.map((item) => ({ label: item, value: item })),
                  ]}
                  onChange={(value) => updateParam(index, String(value))}
                />
              ) : (
                <Input
                  size="small"
                  className="param-input"
                  value={row.value}
                  placeholder={row.desc || '请输入'}
                  onChange={(value) => updateParam(index, value)}
                />
              )}
            </div>
          ))}
        </div>
      </div>

      {result && (
        <div className="debug-result">
          <div className="debug-result-head">
            <span className={`resp-status ${result.status === '200' ? 'is-ok' : 'is-bad'}`}>
              {result.status === '200' ? '请求成功' : result.message}
            </span>
            <span className="debug-hint">耗时 {elapsed} ms</span>
            <span className="debug-hint">响应体</span>
          </div>
          {typeof result.result !== 'string' ? (
            <div className="debug-empty">接口无响应或地址不可访问</div>
          ) : body.isJson ? (
            <JsonViewer
              value={body.text}
              width="100%"
              height={300}
              showSearch={false}
              options={{ readOnly: true, autoWrap: true }}
            />
          ) : (
            <pre className="code-block">{body.text}</pre>
          )}
        </div>
      )}
    </div>
  );
}
