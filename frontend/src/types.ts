export interface SiteConfig {
  title: string;
  version: string;
  copyright: string;
  needPass: boolean;
}

export type EndpointSource = 'annotation' | 'route' | 'class' | 'none';

export interface Endpoint {
  url: string;
  method: string;
  source: EndpointSource;
}

export interface DocLeaf {
  type: 'doc';
  id: string;
  title: string;
  method: string;
  url: string;
  source: EndpointSource;
  desc: string;
  author: string;
}

export interface ModuleNode {
  type: 'module';
  title: string;
  children: DocLeaf[];
}

export interface ClassNode {
  type: 'class';
  title: string;
  desc: string;
  class: string;
  warnings: string[];
  children: Array<ModuleNode | DocLeaf>;
}

export interface GroupNode {
  type: 'group';
  title: string;
  children: ClassNode[];
}

export type TreeNode = GroupNode | ClassNode | ModuleNode | DocLeaf;

export interface Field {
  name: string;
  type: string;
  enum: string[];
  require: string;
  default: string;
  desc: string;
  raw: string;
  php_type: boolean;
}

export interface ReturnNode {
  name: string;
  type: string;
  desc: string;
  isArray: boolean;
  source: string;
  children: ReturnNode[];
}

export interface Alternative {
  url: string;
  method: string;
}

export interface Detail {
  id: string;
  class: string;
  action: string;
  title: string;
  desc: string;
  author: string;
  version: string;
  endpoint: Endpoint;
  params: Field[];
  headers: Field[];
  returns: Field[];
  returnType: string;
  throws: string[];
  warnings: string[];
  returnTree: ReturnNode[];
  returnExample: unknown;
  endpointAlternatives: Alternative[];
  curl_code: string;
}

export interface DebugResult {
  status: string;
  message: string;
  result: string | false;
}

export interface OpenTab {
  id: string;
  title: string;
  method: string;
  url: string;
}
