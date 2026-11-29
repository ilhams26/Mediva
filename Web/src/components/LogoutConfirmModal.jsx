import { ArrowRightOnRectangleIcon } from '@heroicons/react/24/outline';
import { ConfirmDialog } from './ConfirmDialog';

export function LogoutConfirmModal({ isOpen, onClose, onConfirm, loading = false }) {
  return (
    <ConfirmDialog
      isOpen={isOpen}
      onClose={onClose}
      onConfirm={onConfirm}
      loading={loading}
      variant="danger"
      icon={ArrowRightOnRectangleIcon}
      title="Konfirmasi Logout"
      description="Apakah Anda yakin ingin keluar dari sistem Mediva? Sesi aktif Anda akan diakhiri."
      confirmLabel="Ya, Keluar"
      cancelLabel="Batal"
    />
  );
}
