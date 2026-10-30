import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Button, Input, Spin, Tabs, Toast } from '@douyinfe/semi-ui';
import { IconCode, IconRefresh, IconSearch } from '@douyinfe/semi-icons';
import { api, ApiError } from './api';
import type { Detail, DocLeaf, OpenTab, SiteConfig, TreeNode } from './types';
import { MethodChip, SourceTag } from './ui';
import DocTree from './components/DocTree';
import InfoPanel from './components/InfoPanel';
import PassView from './components/PassView';

type Status = 'loading' | 'pass' | 'ready' | 'error';

function Welcome({ config, stats, onOpen }: {
  config: SiteConfig | null;
  stats: { docs: number; classes: number; groups: number; quick: DocLeaf[] };
  onOpen: (leaf: DocLeaf) => void;
}) {
  return (
    <div className="welcome">
      <div className="welcome-hero">
        <div className="welcome-mark">
          <IconCode size="extra-large" />
        </div>
        <h1>{config?.title || 'API 接口文档'}</h1>
        <p>自动读取控制器注释与路由表，支持在线调试。从左侧目录选择接口，或按 Ctrl + K 搜索。</p>
        <div className="welcome-stats">
          <div className="stat">
            <strong>{stats.groups}</strong>
            <span>分组</span>
          </div>
          <div className="stat">
            <strong>{stats.classes}</strong>
            <span>控制器</span>
          </div>
          <div className="stat">
            <strong>{stats.docs}</strong>
            <span>接口</span>
          </div>
        </div>
      </div>

      {stats.quick.length > 0 && (
        <div className="welcome-grid">
          {stats.quick.map((leaf) => (
            <button type="button" key={leaf.id} className="quick-card" onClick={() => onOpen(leaf)}>
              <div className="quick-card-top">
                <MethodChip method={leaf.method} />
                <SourceTag source={leaf.source} />
              </div>
              <div className="quick-card-title">{leaf.title}</div>
              <div className={`quick-card-url${leaf.url === '' ? ' is-missing' : ''}`}>{leaf.url || '未设置路由'}</div>
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

export default function App() {
  const [config, setConfig] = useState<SiteConfig | null>(null);
  const [status, setStatus] = useState<Status>('loading');
  const [error, setError] = useState('');
  const [tree, setTree] = useState<TreeNode[]>([]);
  const [reloadToken, setReloadToken] = useState(0);

  const [query, setQuery] = useState('');
  const [results, setResults] = useState<DocLeaf[] | null>(null);
  const [searching, setSearching] = useState(false);

  const [tabs, setTabs] = useState<OpenTab[]>([]);
  const [activeKey, setActiveKey] = useState('');
  const [details, setDetails] = useState<Record<string, Detail>>({});
  const [loadingIds, setLoadingIds] = useState<Record<string, boolean>>({});
  const [detailVersion, setDetailVersion] = useState(0);

  const detailsRef = useRef(details);
  detailsRef.current = details;
  const loadingRef = useRef<Set<string>>(new Set());

  useEffect(() => {
    let alive = true;
    (async () => {
      try {
        const cfg = await api.config();
        if (!alive) {
          return;
        }
        setConfig(cfg);
        document.title = cfg.title || 'API 接口文档';

        try {
          const list = await api.list();
          if (!alive) {
            return;
          }
          setTree(list);
          setStatus('ready');
        } catch (e) {
          if (!alive) {
            return;
          }
          if (e instanceof ApiError && e.status === 401) {
            setStatus('pass');
            return;
          }
          throw e;
        }
      } catch (e) {
        if (alive) {
          setError(e instanceof Error ? e.message : '文档加载失败');
          setStatus('error');
        }
      }
    })();

    return () => {
      alive = false;
    };
  }, [reloadToken]);

  useEffect(() => {
    const kw = query.trim();
    if (status !== 'ready' || kw === '') {
      setResults(null);
      setSearching(false);
      return;
    }

    let alive = true;
    setSearching(true);
    const timer = window.setTimeout(async () => {
      try {
        const list = await api.search(kw);
        if (alive) {
          setResults(list);
        }
      } catch (e) {
        if (alive && e instanceof ApiError && e.status === 401) {
          setStatus('pass');
        }
      } finally {
        if (alive) {
          setSearching(false);
        }
      }
    }, 250);

    return () => {
      alive = false;
      window.clearTimeout(timer);
    };
  }, [query, status]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        document.querySelector<HTMLInputElement>('.topbar-search input')?.focus();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  const loadDetail = useCallback(async (id: string) => {
    if (detailsRef.current[id] || loadingRef.current.has(id)) {
      return;
    }
    loadingRef.current.add(id);
    setLoadingIds((prev) => ({ ...prev, [id]: true }));
    try {
      const detail = await api.info(id);
      setDetails((prev) => ({ ...prev, [id]: detail }));
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        setStatus('pass');
        return;
      }
      Toast.error(e instanceof Error ? e.message : '接口详情加载失败');
    } finally {
      loadingRef.current.delete(id);
      setLoadingIds((prev) => {
        const next = { ...prev };
        delete next[id];
        return next;
      });
    }
  }, []);

  useEffect(() => {
    if (status === 'ready' && activeKey !== '') {
      void loadDetail(activeKey);
    }
  }, [status, activeKey, detailVersion, loadDetail]);

  const openLeaf = useCallback((leaf: DocLeaf) => {
    setTabs((prev) => {
      if (prev.some((tab) => tab.id === leaf.id)) {
        return prev;
      }
      return [...prev, { id: leaf.id, title: leaf.title, method: leaf.method, url: leaf.url }];
    });
    setActiveKey(leaf.id);
  }, []);

  const closeTab = (key: string) => {
    const index = tabs.findIndex((tab) => tab.id === key);
    const next = tabs.filter((tab) => tab.id !== key);
    setTabs(next);
    if (activeKey === key) {
      setActiveKey(next[Math.max(0, index - 1)]?.id ?? '');
    }
  };

  const refresh = () => {
    detailsRef.current = {};
    loadingRef.current.clear();
    setDetails({});
    setLoadingIds({});
    setDetailVersion((version) => version + 1);
    setReloadToken((token) => token + 1);
  };

  const stats = useMemo(() => {
    let docs = 0;
    let classes = 0;
    let groups = 0;
    const quick: DocLeaf[] = [];

    const walk = (nodes: TreeNode[]) => {
      nodes.forEach((node) => {
        if (node.type === 'group') {
          groups += 1;
          walk(node.children);
        } else if (node.type === 'class') {
          classes += 1;
          walk(node.children);
        } else if (node.type === 'module') {
          walk(node.children);
        } else {
          docs += 1;
          if (quick.length < 6) {
            quick.push(node);
          }
        }
      });
    };
    walk(tree);

    return { docs, classes, groups, quick };
  }, [tree]);

  if (status === 'loading') {
    return (
      <div className="center-page">
        <Spin size="large" />
        <p className="center-text">正在解析接口文档…</p>
      </div>
    );
  }

  if (status === 'error') {
    return (
      <div className="center-page">
        <div className="error-card">
          <div className="error-title">文档加载失败</div>
          <p>{error}</p>
          <Button
            theme="solid"
            type="primary"
            onClick={() => {
              setStatus('loading');
              setError('');
              setReloadToken((token) => token + 1);
            }}
          >
            重新加载
          </Button>
        </div>
      </div>
    );
  }

  if (status === 'pass') {
    return (
      <PassView
        config={config}
        onSuccess={() => {
          setStatus('loading');
          setReloadToken((token) => token + 1);
        }}
      />
    );
  }

  return (
    <div className="app">
      <header className="topbar">
        <div className="brand">
          <span className="brand-mark">
            <IconCode />
          </span>
          <div className="brand-text">
            <div className="brand-title">{config?.title || 'API 接口文档'}</div>
            <div className="brand-sub">ThinkPHP API Doc</div>
          </div>
          {config?.version && <span className="brand-version">v{config.version}</span>}
        </div>

        <div className="topbar-search">
          <Input
            prefix={<IconSearch />}
            value={query}
            showClear
            placeholder="搜索接口标题或地址…"
            onChange={(value) => setQuery(value)}
          />
        </div>

        <div className="topbar-right">
          <Button
            className="topbar-btn"
            theme="borderless"
            type="tertiary"
            icon={<IconRefresh />}
            onClick={refresh}
          >
            刷新
          </Button>
          <span className="topbar-copyright">{config?.copyright || 'Powered by think-apidoc'}</span>
        </div>
      </header>

      <div className="body">
        <DocTree
          tree={tree}
          results={results}
          searching={searching}
          query={query}
          activeId={activeKey}
          onOpen={openLeaf}
        />

        <main className="content">
          {tabs.length === 0 ? (
            <div className="content-scroll">
              <Welcome config={config} stats={stats} onOpen={openLeaf} />
            </div>
          ) : (
            <Tabs
              className="doc-tabs"
              type="card"
              activeKey={activeKey}
              onChange={(key) => setActiveKey(String(key))}
              onTabClose={(key) => closeTab(String(key))}
            >
              {tabs.map((tab) => (
                <Tabs.TabPane
                  key={tab.id}
                  itemKey={tab.id}
                  closable
                  tab={
                    <span className="tab-label">
                      <MethodChip method={tab.method} />
                      <span className="tab-title">{tab.title}</span>
                    </span>
                  }
                >
                  <div className="pane">
                    {details[tab.id] ? (
                      <InfoPanel detail={details[tab.id]} />
                    ) : (
                      <div className="pane-loading">
                        <Spin size="large" />
                        {loadingIds[tab.id] ? <span className="center-text">加载接口详情…</span> : null}
                      </div>
                    )}
                  </div>
                </Tabs.TabPane>
              ))}
            </Tabs>
          )}
        </main>
      </div>
    </div>
  );
}
