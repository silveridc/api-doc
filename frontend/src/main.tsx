import React from 'react';
import ReactDOM from 'react-dom/client';
// 按需引入：组件自己的样式由各自模块带入，这里补设计变量和图标基础样式
import '@douyinfe/semi-ui/lib/es/_base/base.css';
import '@douyinfe/semi-icons/lib/es/styles/icons.css';
import './styles.css';
import App from './App';

ReactDOM.createRoot(document.getElementById('root') as HTMLElement).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>,
);
