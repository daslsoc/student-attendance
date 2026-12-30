// jQuery + DataTables (Bootstrap 5 styling) for the Edit Attendance and Full
// Year Report grids. Bundled by Vite from npm, not loaded from a CDN, so
// Dependabot can patch them. Versions are pinned in package.json (same as the
// CDN builds they replace: jQuery 3.7.1, DataTables 2.1.8).
//
// The views' inline init scripts use the globals, so expose them here. Those
// scripts run on DOMContentLoaded, which fires after this deferred module.
import jQuery from 'jquery';
import DataTable from 'datatables.net-bs5';
import 'datatables.net-bs5/css/dataTables.bootstrap5.css';

window.$ = window.jQuery = jQuery;
window.DataTable = DataTable;
