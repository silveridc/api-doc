import { useState } from 'react';
import { Button, Input } from '@douyinfe/semi-ui';
import { IconLock } from '@douyinfe/semi-icons';
import { api, ApiError } from '../api';
import type { SiteConfig } from '../types';

interface Props {
  config: SiteConfig | null;
  onSuccess: () => void;
}

export default function PassView({ config, onSuccess }: Props) {
  const [pass, setPass] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);

  const submit = async () => {
    if (pass === '' || loading) {
      return;
    }
    setLoading(true);
    setError('');
    try {
      const res = await api.login(pass);
      if (String(res.status) === '200') {
        onSuccess();
      } else {
        setError(res.message || '密码错误');
      }
    } catch (e) {
      setError(e instanceof ApiError ? e.message : '网络异常，请稍后重试');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="pass-page">
      <div className="pass-orb pass-orb-a" />
      <div className="pass-orb pass-orb-b" />
      <div className="pass-card">
        <div className="pass-lock">
          <IconLock size="extra-large" />
        </div>
        <h1 className="pass-title">{config?.title || 'API 接口文档'}</h1>
        <p className="pass-sub">该文档已开启访问验证，请输入访问密码</p>
        <Input
          mode="password"
          size="large"
          className="pass-input"
          placeholder="访问密码"
          prefix={<IconLock />}
          value={pass}
          onChange={setPass}
          onEnterPress={submit}
          autoFocus
        />
        {error !== '' && <div className="pass-error">{error}</div>}
        <Button
          theme="solid"
          type="primary"
          size="large"
          block
          loading={loading}
          className="pass-btn"
          onClick={submit}
        >
          进入文档
        </Button>
        <div className="pass-foot">
          {config?.version ? `v${config.version}` : ''}
          {config?.copyright ? ` · ${config.copyright}` : ''}
        </div>
      </div>
    </div>
  );
}
