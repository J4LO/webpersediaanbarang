<x-confirm-delete-modal
    name="barang-delete-{{ $item->id }}"
    dialogId="delete-barang-{{ $item->id }}"
    :title="__('Hapus Barang?')"
    :subtitle="__('Konfirmasi penghapusan permanen master data barang')"
    :action="route('barang.destroy', $item->id)"
    :confirmLabel="__('Hapus Barang')"
    :loadingLabel="__('Menghapus...')"
    :cancelLabel="__('Kembali')"
    :details="[
        ['label' => __('ID Barang'), 'value' => $item->id],
        ['label' => __('Nama Barang'), 'value' => $item->name],
    ]"
    :noticeTitle="__('Barang ini belum memiliki riwayat transaksi FIFO.')"
    :notice="__('Penghapusan master barang bersifat permanen, namun jejak audit penghapusan tetap tercatat di sistem.')"
/>
