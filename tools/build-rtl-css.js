#!/usr/bin/env node
'use strict';

/**
 * 启灵主题前台 RTL 样式自动构建脚本
 *
 * 仅处理前台样式（跳过 admin*、editor-style、frontend-builder、vendor、*.source.css），
 * 生成 WordPress 标准 *-rtl.css 与 *-rtl.min.css，并同步刷新 modules.min.css。
 *
 * 用法：
 *   node tools/build-rtl-css.js
 * （如未全局安装 rtlcss，可通过 NODE_PATH 指向包含 rtlcss 的 node_modules 目录）
 */

const fs = require('fs');
const path = require('path');

let rtlcss;
try {
  rtlcss = require('rtlcss');
} catch (err) {
  console.error('[build-rtl-css] 缺少依赖 rtlcss。请先安装：npm install -g rtlcss（或通过 NODE_PATH 指定）。');
  process.exit(1);
}

const root = path.resolve(__dirname, '..');
const cssDir = path.join(root, 'assets', 'css');
const splitDir = path.join(cssDir, 'modules-split');

const EXCLUDED_TOP_FILES = new Set([
  'admin.css',
  'admin-account-deletion.css',
  'editor-style.css',
  'frontend-builder.css',
  'international-typography.css',
]);

const MINIFIED_PAIRS = [
  'main.css',
  'modules.css',
  'modules-hero.css',
];

function minifyCss(css) {
  return String(css || '')
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .replace(/\s+/g, ' ')
    .replace(/\s*([{}:;,>~])\s*/g, '$1')
    .replace(/;}/g, '}')
    .replace(/\s*!important/g, '!important')
    .trim();
}

function buildRtl(sourceCss) {
  return rtlcss.process(sourceCss, {
    autoRename: false,
    clean: true,
    greedy: false,
    useCalc: false,
  });
}

function processFile(filePath, generateMin) {
  const source = fs.readFileSync(filePath, 'utf8');
  const rtlContent = buildRtl(source);
  const rtlPath = filePath.replace(/\.css$/i, '-rtl.css');
  fs.writeFileSync(rtlPath, rtlContent.endsWith('\n') ? rtlContent : rtlContent + '\n', 'utf8');

  let minCount = 0;
  if (generateMin) {
    const rtlMinPath = filePath.replace(/\.css$/i, '-rtl.min.css');
    fs.writeFileSync(rtlMinPath, minifyCss(rtlContent), 'utf8');
    minCount = 1;
  }

  return { rtlPath, minCount };
}

function main() {
  let rtlFilesCount = 0;
  let rtlMinFilesCount = 0;

  // 1. 同步刷新 modules.min.css，确保与最新 modules.css 一致
  const modulesCssPath = path.join(cssDir, 'modules.css');
  const modulesMinPath = path.join(cssDir, 'modules.min.css');
  if (fs.existsSync(modulesCssPath)) {
    fs.writeFileSync(modulesMinPath, minifyCss(fs.readFileSync(modulesCssPath, 'utf8')), 'utf8');
  }

  // 2. 处理 assets/css/ 顶层前台样式
  const topFiles = fs.readdirSync(cssDir)
    .filter((name) => {
      if (!name.endsWith('.css')) return false;
      if (name.endsWith('.min.css') || name.endsWith('.source.css') || name.endsWith('-rtl.css')) return false;
      if (EXCLUDED_TOP_FILES.has(name)) return false;
      return true;
    })
    .sort();

  for (const name of topFiles) {
    const fullPath = path.join(cssDir, name);
    const needMin = MINIFIED_PAIRS.includes(name);
    const res = processFile(fullPath, needMin);
    rtlFilesCount += 1;
    rtlMinFilesCount += res.minCount;
  }

  // 3. 处理 assets/css/modules-split/ 拆分模块样式
  if (fs.existsSync(splitDir)) {
    const splitFiles = fs.readdirSync(splitDir)
      .filter((name) => name.endsWith('.css') && !name.endsWith('-rtl.css') && !name.endsWith('.min.css'))
      .sort();

    for (const name of splitFiles) {
      const fullPath = path.join(splitDir, name);
      processFile(fullPath, false);
      rtlFilesCount += 1;
    }
  }

  console.log(`[build-rtl-css] 完成：生成 ${rtlFilesCount} 个 *-rtl.css，${rtlMinFilesCount} 个 *-rtl.min.css，并已同步 modules.min.css。`);
}

main();
