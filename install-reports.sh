#!/usr/bin/env bash
# Installs the Reports module into the Laravel project in the current directory.
# Safe to run more than once. Review the result with: git status && git diff
set -euo pipefail

if [ ! -f artisan ] || [ ! -d app ] || [ ! -f routes/web.php ]; then
  echo "Run this from the project root (the folder that contains artisan)." >&2
  exit 1
fi

if ! command -v node >/dev/null 2>&1; then
  echo "Node.js is required for the small edits to existing files (your project already uses it)." >&2
  exit 1
fi

echo "==> Registering the module in existing files"

node - <<'JS'
const fs = require('fs');

function edit(file, fn) {
  if (!fs.existsSync(file)) { console.log(`  ! ${file} not found - see manual step below`); return false; }
  const before = fs.readFileSync(file, 'utf8');
  const after = fn(before);
  if (after === null) { console.log(`  = ${file} already done`); return true; }
  if (after === false) { return false; }
  fs.writeFileSync(file, after);
  console.log(`  + ${file}`);
  return true;
}

// 1. routes/web.php: load routes/reports.php (same pattern as crm.php and chat.php)
edit('routes/web.php', (s) => {
  if (s.includes("reports.php")) return null;
  return s.replace(/\s*$/, '\nrequire __DIR__.\'/reports.php\';\n');
});

// 2. bootstrap/providers.php: register ReportServiceProvider
const okProviders = edit('bootstrap/providers.php', (s) => {
  if (s.includes('ReportServiceProvider')) return null;
  const idx = s.lastIndexOf('];');
  if (idx === -1) { console.log("  ! could not find the end of the providers list"); return false; }
  let head = s.slice(0, idx).trimEnd();
  if (!head.endsWith(',') && !head.endsWith('[')) head += ',';
  s = head + '\n    App\\Providers\\ReportServiceProvider::class,\n' + s.slice(idx);
  return s;
});
if (!okProviders) console.log("  MANUAL: add App\\Providers\\ReportServiceProvider::class to bootstrap/providers.php");

// 3. Sidebar: add "Reports" to the Operations group
const okNav = edit('resources/js/layouts/app-layout.tsx', (s) => {
  if (s.includes("href: '/reports'")) return null;
  const re = /(href:\s*'\/meetings',[\s\S]*?show:\s*can\('meetings\.view'\),\s*\},)/;
  if (!re.test(s)) { console.log("  ! could not find the Meetings item in the sidebar"); return false; }
  if (!/BarChart3/.test(s)) console.log("  ! BarChart3 is not imported in app-layout.tsx - add it to the lucide-react import");
  const item = "\n        {\n            href: '/reports',\n            label: 'Reports',\n            icon: BarChart3,\n            show: can('reports.view'),\n        },";
  return s.replace(re, (m) => m + item);
});
if (!okNav) console.log("  MANUAL: add { href: '/reports', label: 'Reports', icon: BarChart3, show: can('reports.view') } to the operations list in resources/js/layouts/app-layout.tsx");
JS

echo "==> Clearing caches"
php artisan optimize:clear

echo "==> Creating the reports.* permissions"
php artisan reports:sync-permissions

echo "==> Checking the module against your database"
php artisan reports:check || echo "(see the lines marked FAIL above)"

cat <<'MSG'

Done. Next:
  1. npm run build        (or keep `npm run dev` running)
  2. php artisan reports:check --user=1     # runs every report as user 1 (use your administrator's id)
  3. Open /reports. Give reports.view / reports.export / reports.view_hr to other roles under Roles & Permissions.
MSG
