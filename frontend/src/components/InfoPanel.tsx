import type { ReactNode } from 'react';
import { Banner, Button, JsonViewer, Table, Tag } from '@douyinfe/semi-ui';
import { IconCopy } from '@douyinfe/semi-icons';
import type { Detail, Field, ReturnNode } from '../types';
import { MethodChip, SourceTag, copyText } from '../ui';
import DebugPanel from './DebugPanel';

interface KeyedReturn extends ReturnNode {
  _key: string;
  children: KeyedReturn[];
}

function keyedReturns(nodes: ReturnNode[], prefix = ''): KeyedReturn[] {
  return nodes.map((node, index) => ({
    ...node,
    _key: `${prefix}${index}`,
    children: keyedReturns(node.children, `${prefix}${index}.`),
  }));
}

function Section({
  title,
  count,
  extra,
  children,
}: {
  title: string;
  count?: number;
  extra?: ReactNode;
  children: ReactNode;
}) {
  return (
    <section className="card">
      <div className="card-head">
        <h2>{title}</h2>
        {count !== undefined && <span className="card-count">{count}</span>}
        {extra && <div className="card-extra">{extra}</div>}
      </div>
      {children}
    </section>
  );
}

function EmptyRow({ text }: { text: string }) {
  return <div className="table-empty">{text}</div>;
}

const returnColumns = [
  {
    title: '字段',
    dataIndex: 'name',
    width: 260,
    render: (name: string, row: KeyedReturn) => (
      <span className="field-name">
        <code>
          {name}
          {row.isArray ? '[]' : ''}
        </code>
      </span>
    ),
  },
  {
    title: '类型',
    dataIndex: 'type',
    width: 160,
    render: (type: string) => (type === '' ? <span className="muted">—</span> : <code className="type-code">{type}</code>),
  },
  {
    title: '说明',
    dataIndex: 'desc',
    render: (desc: string) => (desc === '' ? <span className="muted">—</span> : desc),
  },
];

export default function InfoPanel({ detail }: { detail: Detail }) {
  const example = JSON.stringify(detail.returnExample, null, 2) ?? '';
  const rows = keyedReturns(detail.returnTree);

  return (
    <div className="info">
      <section className="info-hero">
        <div className="info-title-row">
          <MethodChip method={detail.endpoint.method} size="md" />
          <h1>{detail.title}</h1>
          <SourceTag source={detail.endpoint.source} />
        </div>
        <div className="info-url-row">
          <code className={`info-url${detail.endpoint.url === '' ? ' is-missing' : ''}`}>
            {detail.endpoint.url || '未设置路由'}
          </code>
          {detail.endpoint.url !== '' && (
            <Button
              size="small"
              theme="light"
              type="tertiary"
              icon={<IconCopy />}
              onClick={() => void copyText(detail.endpoint.url)}
            >
              复制地址
            </Button>
          )}
        </div>
        <div className="info-meta">
          {detail.author !== '' && <span>作者 {detail.author}</span>}
          {detail.version !== '' && <span>版本 {detail.version}</span>}
          <span className="mono">
            {detail.class}::{detail.action}
          </span>
        </div>
        {detail.desc !== '' && <p className="info-desc">{detail.desc}</p>}
      </section>

      {detail.endpoint.source === 'none' && (
        <Banner
          className="info-banner"
          fullMode={false}
          bordered
          type="warning"
          title="未设置路由"
          description="该接口既没有 @endpoint，也没有匹配到路由表或类上的地址。请补充注释，或在 route 目录中注册路由。"
        />
      )}

      {detail.warnings.length > 0 && (
        <Banner
          className="info-banner"
          fullMode={false}
          bordered
          type="danger"
          title="注释解析提示"
          description={
            <ul className="warning-list">
              {detail.warnings.map((item, index) => (
                <li key={index}>{item}</li>
              ))}
            </ul>
          }
        />
      )}

      <Section title="请求头" count={detail.headers.length}>
        {detail.headers.length === 0 ? (
          <EmptyRow text="无请求头" />
        ) : (
          <Table<Field>
            dataSource={detail.headers}
            rowKey="name"
            pagination={false}
            size="small"
            columns={[
              {
                title: '名称',
                dataIndex: 'name',
                width: 240,
                render: (name: string) => <code className="field-code">{name}</code>,
              },
              {
                title: '必填',
                dataIndex: 'require',
                width: 100,
                render: (require: string) =>
                  require === '1' ? <Tag size="small" color="red" type="light">必填</Tag> : <span className="muted">否</span>,
              },
              {
                title: '说明',
                dataIndex: 'desc',
                render: (desc: string) => (desc === '' ? <span className="muted">—</span> : desc),
              },
            ]}
          />
        )}
      </Section>

      <Section title="请求参数" count={detail.params.length}>
        {detail.params.length === 0 ? (
          <EmptyRow text="无请求参数" />
        ) : (
          <Table<Field>
            dataSource={detail.params}
            rowKey="name"
            pagination={false}
            size="small"
            columns={[
              {
                title: '参数名',
                dataIndex: 'name',
                width: 220,
                render: (name: string, row: Field) => (
                  <span className="field-name">
                    <code className="field-code">{name}</code>
                    {row.require === '1' && <span className="req-mark">*</span>}
                  </span>
                ),
              },
              {
                title: '类型',
                dataIndex: 'type',
                width: 220,
                render: (type: string, row: Field) => (
                  <span className="field-type">
                    {type === '' ? <span className="muted">—</span> : <code className="type-code">{type}</code>}
                    {row.enum.map((item) => (
                      <Tag key={item} size="small" color="light-blue" type="ghost">
                        {item}
                      </Tag>
                    ))}
                  </span>
                ),
              },
              {
                title: '默认值',
                dataIndex: 'default',
                width: 140,
                render: (value: string) => (value === '' ? <span className="muted">—</span> : <code className="field-code">{value}</code>),
              },
              {
                title: '说明',
                dataIndex: 'desc',
                render: (desc: string) => (desc === '' ? <span className="muted">—</span> : desc),
              },
            ]}
          />
        )}
      </Section>

      <Section
        title="返回字段"
        count={detail.returns.length}
        extra={
          detail.returnType !== '' ? <code className="return-type">返回类型：{detail.returnType}</code> : undefined
        }
      >
        {rows.length === 0 ? (
          <EmptyRow text="无返回字段" />
        ) : (
          <Table<KeyedReturn>
            dataSource={rows}
            rowKey="_key"
            pagination={false}
            size="small"
            childrenRecordName="children"
            defaultExpandAllRows
            columns={returnColumns}
          />
        )}
      </Section>

      <Section
        title="返回示例"
        extra={
          example !== '' ? (
            <Button
              size="small"
              theme="borderless"
              type="tertiary"
              icon={<IconCopy />}
              onClick={() => void copyText(example)}
            >
              复制 JSON
            </Button>
          ) : undefined
        }
      >
        {example === '' ? (
          <EmptyRow text="暂无示例" />
        ) : (
          <JsonViewer
            value={example}
            width="100%"
            height={280}
            showSearch={false}
            options={{ readOnly: true, autoWrap: true }}
          />
        )}
      </Section>

      {detail.throws.length > 0 && (
        <Section title="可能抛出" count={detail.throws.length}>
          <div className="throws-list">
            {detail.throws.map((item) => (
              <code className="throw-code" key={item}>
                {item}
              </code>
            ))}
          </div>
        </Section>
      )}

      <Section title="在线调试">
        <DebugPanel detail={detail} />
      </Section>

      <Section
        title="curl 命令"
        extra={
          <Button
            size="small"
            theme="borderless"
            type="tertiary"
            icon={<IconCopy />}
            onClick={() => void copyText(detail.curl_code)}
          >
            复制
          </Button>
        }
      >
        <pre className="code-block curl-block">{detail.curl_code}</pre>
      </Section>
    </div>
  );
}
