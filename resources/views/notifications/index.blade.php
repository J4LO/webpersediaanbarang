<x-app-layout>
    <div class="app-page"><div class="app-page-content space-y-5">
            <x-page-header><div><h1 class="text-2xl font-semibold tracking-tight text-slate-900">Notifikasi</h1><p class="mt-1 text-sm text-slate-500">Riwayat aktivitas dan kondisi persediaan.</p></div></x-page-header>

        <div class="flex flex-wrap gap-2"><a href="{{ route('notifications.index') }}" class="rounded-lg border px-3 py-2 text-sm">Semua</a><a href="{{ route('notifications.index',['status'=>'unread']) }}" class="rounded-lg border px-3 py-2 text-sm">Belum Dibaca</a><a href="{{ route('notifications.index',['status'=>'read']) }}" class="rounded-lg border px-3 py-2 text-sm">Sudah Dibaca</a>
        @foreach(['low_stock'=>'Persediaan menipis','out_of_stock'=>'Persediaan habis','stock_in'=>'Barang masuk','stock_out'=>'Barang keluar','aging_stock'=>'Persediaan lama'] as $type=>$label)<a href="{{ route('notifications.index',['type'=>$type]) }}" class="rounded-lg border px-3 py-2 text-sm">{{ $label }}</a>@endforeach</div>
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            @forelse($notifications as $notification)<form method="POST" action="{{ route('notifications.read',$notification) }}" class="border-b border-slate-100">@csrf<button class="flex w-full gap-4 p-5 text-left hover:bg-slate-50"><span class="min-w-0 flex-1"><strong class="block">{{ data_get($notification->data,'title') }}</strong><span class="mt-1 block text-sm text-slate-600">{{ data_get($notification->data,'message') }}</span><span class="mt-1 block text-xs text-slate-500">{{ $notification->created_at->diffForHumans() }}</span></span>@if(!$notification->read_at)<span class="mt-2 h-2 w-2 rounded-full bg-emerald-700"></span>@endif</button></form>@empty<div class="p-12 text-center"><x-lucide-bell class="mx-auto mb-3 h-8 w-8 text-slate-400"/><p class="font-medium">Belum ada notifikasi</p><p class="mt-1 text-sm text-slate-500">Notifikasi terbaru akan muncul di sini.</p></div>@endforelse
            <div class="p-4">{{ $notifications->links() }}</div>
        </div>
    </div></div>
</x-app-layout>
