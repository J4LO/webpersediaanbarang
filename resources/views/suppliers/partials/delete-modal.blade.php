<x-confirm-delete-modal
    name="supplier-delete-{{ $supplier->id }}"
    dialogId="delete-supplier-{{ $supplier->id }}"
    :title="__('Hapus Supplier?')"
    :subtitle="__('Konfirmasi penghapusan master data supplier')"
    :action="route('suppliers.destroy', $supplier->id)"
    :confirmLabel="__('Hapus Supplier')"
    :loadingLabel="__('Menghapus...')"
    :cancelLabel="__('Kembali')"
    :details="[
        ['label' => __('ID Supplier'), 'value' => $supplier->id],
        ['label' => __('Nama Supplier'), 'value' => $supplier->name],
    ]"
    :noticeTitle="__('Supplier ini belum memiliki riwayat transaksi.')"
    :notice="__('Penghapusan master supplier bersifat permanen, namun jejak audit penghapusan tetap tercatat di sistem.')"
/>
