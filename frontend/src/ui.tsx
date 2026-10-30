import { Tag, Toast } from '@douyinfe/semi-ui';
import type { EndpointSource } from './types';

const METHOD_CLASS: Record<string, string> = {
  get: 'get',
  post: 'post',
  put: 'put',
  delete: 'delete',
  patch: 'patch',
  options: 'options',
  head: 'options',
};

export function MethodChip({ method, size }: { method: string; size?: 'sm' | 'md' }) {
  const first = (method.split('/')[0] || '').trim().toLowerCase();
  const kind = METHOD_CLASS[first] || 'none';

  return <span className={`mchip mchip-${kind}${size === 'md' ? ' mchip-md' : ''}`}>{method || '—'}</span>;
}

const SOURCE_META: Record<EndpointSource, { label: string; color: 'blue' | 'green' | 'violet' | 'red' }> = {
  annotation: { label: '接口注释', color: 'blue' },
  route: { label: '路由表', color: 'green' },
  class: { label: '类注解推导', color: 'violet' },
  none: { label: '未设置路由', color: 'red' },
};

export function SourceTag({ source }: { source: EndpointSource }) {
  const meta = SOURCE_META[source] ?? SOURCE_META.none;

  return (
    <Tag size="small" color={meta.color} type="light">
      {meta.label}
    </Tag>
  );
}

export function methodsOf(method: string): string[] {
  const list = method
    .split(/[/,]/)
    .map((item) => item.trim().toUpperCase())
    .filter(Boolean);

  return list.length > 0 ? list : ['GET'];
}

/**
 * 调试请求走服务端 curl，必须是绝对地址。开发环境指向 Vite 代理的目标，避免打到前端 dev server。
 */
export function resolveDebugUrl(url: string): string {
  if (url === '') {
    return '';
  }
  if (/^https?:\/\//i.test(url)) {
    return url;
  }
  const origin =
    import.meta.env.DEV && import.meta.env.VITE_API_TARGET ? import.meta.env.VITE_API_TARGET : window.location.origin;

  return origin.replace(/\/+$/, '') + (url.startsWith('/') ? url : '/' + url);
}

export async function copyText(text: string): Promise<void> {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
    } else {
      const area = document.createElement('textarea');
      area.value = text;
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      document.execCommand('copy');
      document.body.removeChild(area);
    }
    Toast.success('已复制');
  } catch {
    Toast.error('复制失败，请手动选择文本');
  }
}
