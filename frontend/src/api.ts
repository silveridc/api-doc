import type { Detail, DebugResult, DocLeaf, SiteConfig, TreeNode } from './types';

// 固定与后端 src/routes.php 的分组前缀一致；修改 doc.route_prefix 需重新构建前端
const BASE = '/apidoc';

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(BASE + path, { credentials: 'include', ...init });
  const text = await res.text();
  let body: unknown = null;
  try {
    body = text === '' ? null : JSON.parse(text);
  } catch {
    body = null;
  }

  if (!res.ok) {
    const message =
      body && typeof body === 'object' && 'message' in body ? String((body as { message: unknown }).message) : '';
    throw new ApiError(res.status, message || `请求失败（HTTP ${res.status}）`);
  }

  return body as T;
}

export const api = {
  config(): Promise<SiteConfig> {
    return request<SiteConfig>('/api/config');
  },

  async list(): Promise<TreeNode[]> {
    const data = await request<{ list: TreeNode[] }>('/api/list');
    return data.list;
  },

  async search(query: string): Promise<DocLeaf[]> {
    const data = await request<{ list: DocLeaf[] }>(`/api/search?query=${encodeURIComponent(query)}`);
    return data.list;
  },

  info(id: string): Promise<Detail> {
    return request<Detail>(`/api/info?name=${encodeURIComponent(id)}`);
  },

  login(pass: string): Promise<{ status: string; message: string }> {
    return request<{ status: string; message: string }>('/api/login', {
      method: 'POST',
      body: new URLSearchParams({ pass }),
    });
  },

  debug(form: URLSearchParams): Promise<DebugResult> {
    return request<DebugResult>('/api/debug', { method: 'POST', body: form });
  },
};
