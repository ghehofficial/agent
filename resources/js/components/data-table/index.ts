/**
 * The portal's reusable data table: server-side search, filters, sorting and
 * paging over Inertia; column visibility; single and bulk delete; CSV and PDF
 * export; CSV import; a table on desktop and cards on phones.
 *
 * The server half lives in `app/Support/Table` (`TableQuery`, `TableExport`,
 * `ImportReport`). The Users and Security screens show how to use both.
 */
export { DataTable } from './data-table';
export type { DataTableProps } from './data-table';
export type * from './types';
