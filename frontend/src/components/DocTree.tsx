import { useMemo } from 'react';
import { Empty, Spin, Tree } from '@douyinfe/semi-ui';
import type { DocLeaf, TreeNode } from '../types';
import { MethodChip } from '../ui';

interface Props {
  tree: TreeNode[];
  results: DocLeaf[] | null;
  searching: boolean;
  query: string;
  activeId: string;
  onOpen: (leaf: DocLeaf) => void;
}

interface Built {
  data: Array<Record<string, unknown>>;
  leaves: Map<string, DocLeaf>;
  total: number;
  classes: number;
}

function LeafLabel({ leaf }: { leaf: DocLeaf }) {
  return (
    <div className="tree-leaf">
      <div className="tree-leaf-line">
        <MethodChip method={leaf.method} />
        <span className="tree-leaf-title">{leaf.title}</span>
      </div>
      <div className={`tree-leaf-url${leaf.url === '' ? ' is-missing' : ''}`}>{leaf.url || '未设置路由'}</div>
    </div>
  );
}

export default function DocTree({ tree, results, searching, query, activeId, onOpen }: Props) {
  const built = useMemo<Built>(() => {
    const leaves = new Map<string, DocLeaf>();
    let total = 0;
    let classes = 0;

    const walk = (nodes: TreeNode[], prefix: string): Array<Record<string, unknown>> =>
      nodes.map((node) => {
        if (node.type === 'group') {
          return {
            key: `g:${node.title}`,
            label: (
              <div className="tree-group">
                <span>{node.title}</span>
              </div>
            ),
            children: walk(node.children, `${node.title}/`),
          };
        }

        if (node.type === 'class') {
          classes += 1;
          return {
            key: `c:${node.class}`,
            label: (
              <div className="tree-class" title={node.desc || node.class}>
                <span>{node.title}</span>
              </div>
            ),
            children: walk(node.children, `${node.class}/`),
          };
        }

        if (node.type === 'module') {
          return {
            key: `m:${prefix}${node.title}`,
            label: (
              <div className="tree-module">
                <span>{node.title}</span>
              </div>
            ),
            children: walk(node.children, `${prefix}${node.title}/`),
          };
        }

        const key = `d:${node.id}`;
        leaves.set(key, node);
        total += 1;

        return {
          key,
          isLeaf: true,
          label: <LeafLabel leaf={node} />,
        };
      });

    return { data: walk(tree, ''), leaves, total, classes };
  }, [tree]);

  if (results !== null) {
    return (
      <aside className="sider">
        <div className="sider-head">
          <span>搜索结果</span>
          <span className="sider-head-count">{searching ? '搜索中…' : `${results.length} 个`}</span>
        </div>
        <div className="sider-scroll">
          {searching && results.length === 0 ? (
            <div className="sider-loading">
              <Spin size="small" />
            </div>
          ) : results.length === 0 ? (
            <div className="search-empty">没有匹配「{query.trim()}」的接口</div>
          ) : (
            results.map((leaf) => (
              <button
                type="button"
                key={leaf.id}
                className={`search-item${activeId === leaf.id ? ' is-active' : ''}`}
                onClick={() => onOpen(leaf)}
              >
                <div className="search-item-line">
                  <MethodChip method={leaf.method} />
                  <span className="search-item-title">{leaf.title}</span>
                </div>
                <div className={`search-item-url${leaf.url === '' ? ' is-missing' : ''}`}>{leaf.url || '未设置路由'}</div>
              </button>
            ))
          )}
        </div>
      </aside>
    );
  }

  return (
    <aside className="sider">
      <div className="sider-head">
        <span>接口目录</span>
        <span className="sider-head-count">
          {built.classes} 个控制器 · {built.total} 个接口
        </span>
      </div>
      <div className="sider-scroll">
        {built.total === 0 ? (
          <Empty
            className="tree-empty"
            title="暂无接口"
            description="在 config/doc.php 里配置控制器，并为方法补上 @title"
          />
        ) : (
          <Tree
            className="doc-tree"
            treeData={built.data}
            blockNode
            showLine
            defaultExpandAll
            value={activeId === '' ? undefined : `d:${activeId}`}
            onSelect={(key, selected) => {
              if (!selected) {
                return;
              }
              const leaf = built.leaves.get(String(key));
              if (leaf) {
                onOpen(leaf);
              }
            }}
          />
        )}
      </div>
    </aside>
  );
}
