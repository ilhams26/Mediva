import { PencilSquareIcon, TrashIcon } from '@heroicons/react/24/outline';
import { TableSkeleton } from './TableSkeleton';
import { EmptyState } from './EmptyState';
import { ErrorState } from './ErrorState';

export function DataTable({
  columns,
  data = [],
  onEdit,
  onDelete,
  renderActions,
  loading = false,
  error = '',
  onRetry,
  emptyMessage = 'Belum ada data tersedia.',
  emptyDescription,
  getRowClassName,
  editLabel = 'Edit',
  deleteLabel = 'Hapus',
  keyField = 'id',
}) {
  const hasActions = Boolean(onEdit || onDelete || renderActions);
  const totalCols = columns.length + (hasActions ? 1 : 0);

  if (!loading && error) {
    return (
      <div className="overflow-hidden rounded-mediva-md border border-mediva-border-soft bg-white">
        <ErrorState message={error} onRetry={onRetry} />
      </div>
    );
  }

  return (
    <div className="overflow-hidden rounded-mediva-md border border-mediva-border-soft bg-white">
      <div className="overflow-x-auto">
        <table className="w-full min-w-[600px] border-collapse text-left text-xs sm:text-[13px]">
          <thead className="bg-mediva-primary text-white">
            <tr>
              {columns.map((col) => (
                <th
                  key={col.key}
                  scope="col"
                  className={`whitespace-nowrap px-4 py-3.5 text-xs font-bold tracking-wide ${
                    col.align === 'right'
                      ? 'text-right'
                      : col.align === 'center'
                        ? 'text-center'
                        : 'text-left'
                  } ${col.headerClassName || ''}`}
                >
                  {col.label}
                </th>
              ))}
              {hasActions && (
                <th
                  scope="col"
                  className="whitespace-nowrap px-4 py-3.5 text-center text-xs font-bold tracking-wide"
                >
                  Aksi
                </th>
              )}
            </tr>
          </thead>
          <tbody className="divide-y divide-mediva-border-soft/80">
            {loading ? (
              <TableSkeleton columns={totalCols} rows={5} />
            ) : data.length === 0 ? (
              <tr>
                <td colSpan={totalCols} className="bg-white">
                  <EmptyState message={emptyMessage} description={emptyDescription} />
                </td>
              </tr>
            ) : (
              data.map((row, idx) => {
                const rowKey = row?.[keyField] ?? idx;
                const rowToneClass = getRowClassName
                  ? getRowClassName(row, idx)
                  : 'bg-white hover:bg-mediva-page/60';

                return (
                  <tr
                    key={rowKey}
                    className={`transition-colors ${rowToneClass}`}
                  >
                    {columns.map((col) => (
                      <td
                        key={col.key}
                        className={`px-4 py-3.5 text-mediva-text ${
                          col.align === 'right'
                            ? 'text-right'
                            : col.align === 'center'
                              ? 'text-center'
                              : 'text-left'
                        } ${col.cellClassName || ''}`}
                      >
                        {col.render ? col.render(row[col.key], row, idx) : (row[col.key] ?? '-')}
                      </td>
                    ))}
                    {hasActions && (
                      <td className="whitespace-nowrap px-4 py-3.5">
                        <div className="flex items-center justify-center gap-1.5">
                          {renderActions ? (
                            renderActions(row, idx)
                          ) : (
                            <>
                              {onEdit && (
                                <button
                                  type="button"
                                  className="rounded-mediva-xs p-1.5 text-mediva-primary transition-colors hover:bg-mediva-info-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary"
                                  onClick={() => onEdit(row)}
                                  title={editLabel}
                                  aria-label={editLabel}
                                >
                                  <PencilSquareIcon className="h-4 w-4" aria-hidden="true" />
                                </button>
                              )}
                              {onDelete && (
                                <button
                                  type="button"
                                  className="rounded-mediva-xs p-1.5 text-red-600 transition-colors hover:bg-mediva-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500"
                                  onClick={() => onDelete(row)}
                                  title={deleteLabel}
                                  aria-label={deleteLabel}
                                >
                                  <TrashIcon className="h-4 w-4" aria-hidden="true" />
                                </button>
                              )}
                            </>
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
