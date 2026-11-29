import { PencilSquareIcon, TrashIcon } from '@heroicons/react/24/outline';
import { TableSkeletonRows } from './Skeleton';

function getDefaultRowTone(status) {
  const key = typeof status === 'string' ? status.trim().toLowerCase() : '';
  switch (key) {
    case 'menipis':
    case 'mendekati kedaluwarsa':
      return 'bg-[#FEF3C7]/85 hover:bg-[#FEF3C7]';
    case 'habis':
    case 'kedaluwarsa':
      return 'bg-[#FEE2E2]/80 hover:bg-[#FEE2E2]';
    default:
      return 'bg-white hover:bg-mediva-page/50';
  }
}

export function DataTable({
  columns,
  data = [],
  onEdit,
  onDelete,
  loading = false,
  getRowClassName,
  emptyMessage = 'Tidak ada data.',
}) {
  const hasActions = Boolean(onEdit || onDelete);
  const colSpan = columns.length + (hasActions ? 1 : 0);

  return (
    <div className="overflow-hidden rounded-xl border border-mediva-border-soft bg-white shadow-sm transition-shadow duration-200 hover:shadow-md">
      <div className="overflow-x-auto">
        <table className="w-full border-collapse bg-white text-xs sm:text-[13px]">
          <thead className="bg-mediva-primary text-white">
            <tr>
              {columns.map((col) => (
                <th
                  key={col.key}
                  className="whitespace-nowrap px-4 py-3.5 text-left text-xs font-bold tracking-wide text-white"
                >
                  {col.label}
                </th>
              ))}
              {hasActions && (
                <th className="whitespace-nowrap px-4 py-3.5 text-center text-xs font-bold tracking-wide text-white">
                  Aksi
                </th>
              )}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100 bg-white">
            {loading ? (
              <TableSkeletonRows columns={colSpan} rows={6} />
            ) : data.length === 0 ? (
              <tr>
                <td colSpan={colSpan} className="bg-white py-10 text-center text-xs text-mediva-muted">
                  {emptyMessage}
                </td>
              </tr>
            ) : (
              data.map((row, idx) => {
                const rowTone = getRowClassName
                  ? getRowClassName(row, idx)
                  : getDefaultRowTone(row?.status);

                return (
                  <tr
                    key={row?.id ?? idx}
                    className={`transition-colors duration-150 ${rowTone}`}
                  >
                    {columns.map((col) => (
                      <td
                        key={col.key}
                        className="px-4 py-3.5 text-slate-700"
                      >
                        {col.render ? col.render(row[col.key], row) : (row[col.key] ?? '-')}
                      </td>
                    ))}
                    {hasActions && (
                      <td className="px-4 py-3.5">
                        <div className="flex items-center justify-center gap-2">
                          {onEdit && (
                            <button
                              type="button"
                              className="rounded-lg p-1.5 text-mediva-primary transition-all duration-150 hover:scale-105 hover:bg-mediva-page active:scale-95"
                              onClick={() => onEdit(row)}
                              title="Edit"
                              aria-label="Edit"
                            >
                              <PencilSquareIcon className="h-5 w-5" aria-hidden="true" />
                            </button>
                          )}
                          {onDelete && (
                            <button
                              type="button"
                              className="rounded-lg p-1.5 text-[#F44336] transition-all duration-150 hover:scale-105 hover:bg-red-100 active:scale-95"
                              onClick={() => onDelete(row)}
                              title="Hapus"
                              aria-label="Hapus"
                            >
                              <TrashIcon className="h-5 w-5" aria-hidden="true" />
                            </button>
                          )}
                        </div>
                      </td>
                    )}
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
