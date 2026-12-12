<div class="relative z-50" x-data="notificationBell()" x-init="init()" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click="toggle()" aria-label="Notifikasi" title="Notifikasi" :aria-expanded="open"
        class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-[#284034] shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-[#508064]">
        <x-lucide-bell class="h-5 w-5" />
        <span x-cloak x-show="unread > 0" x-text="unread > 99 ? '99+' : unread" class="absolute -right-1 -top-1 min-w-4 rounded-full bg-red-600 px-1 text-center text-[10px] font-bold leading-4 text-white"></span>
    </button>
    <section x-cloak x-show="open" x-transition class="absolute right-0 top-12 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl" role="dialog" aria-label="Notifikasi">
        <header class="flex items-center justify-between border-b border-slate-200 p-4"><div><h2 class="font-semibold text-slate-900">Notifikasi <span class="text-xs text-slate-500" x-text="unread"></span></h2></div><button @click="markAll()" class="text-xs font-medium text-emerald-700 hover:underline">Tandai semua dibaca</button></header>
        <div class="max-h-[25rem] overflow-y-auto" aria-live="polite">
            <template x-if="loading"><p class="p-6 text-center text-sm text-slate-500">Memuat notifikasi…</p></template>
            <template x-if="error"><p class="p-6 text-center text-sm text-red-600">Gagal memuat notifikasi. <button @click="load()" class="underline">Coba lagi</button></p></template>
            <template x-if="!loading && !error && items.length === 0"><div class="p-8 text-center"><x-lucide-bell class="mx-auto mb-2 h-7 w-7 text-slate-400"/><p class="font-medium">Belum ada notifikasi</p><p class="mt-1 text-sm text-slate-500">Notifikasi terbaru akan muncul di sini.</p></div></template>
            <template x-for="item in items" :key="item.id"><button @click="visit(item)" class="flex w-full gap-3 border-b border-slate-100 p-4 text-left hover:bg-slate-50" :class="item.read_at ? '' : 'bg-emerald-50/40'"><span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="tone(item.type)"><x-lucide-triangle-alert x-show="item.type === 'low_stock'" class="h-5 w-5"/><x-lucide-package-x x-show="item.type === 'out_of_stock'" class="h-5 w-5"/><x-lucide-package-check x-show="item.type === 'stock_in'" class="h-5 w-5"/><x-lucide-package x-show="['stock_out','aging_stock'].includes(item.type)" class="h-5 w-5"/></span><span class="min-w-0 flex-1"><span class="flex justify-between gap-2"><strong class="text-sm text-slate-900" x-text="item.title"></strong><i x-show="!item.read_at" class="mt-1 h-2 w-2 shrink-0 rounded-full bg-emerald-700"></i></span><span class="mt-1 block text-sm text-slate-600" x-text="item.message"></span><span class="mt-1 block text-xs text-slate-500" x-text="item.created_human"></span></span></button></template>
        </div>
        <a href="{{ route('notifications.index') }}" class="block p-3 text-center text-sm font-medium text-emerald-700 hover:bg-slate-50">Lihat semua notifikasi →</a>
    </section>
</div>
<script>
function notificationBell() { return {
    open:false, unread:0, items:[], loading:false, error:false, timer:null,
    async init(){ await this.load(); this.timer=setInterval(()=>{if(!document.hidden)this.load()},30000); document.addEventListener('visibilitychange',()=>{if(!document.hidden)this.load()}); },
    async load(){this.loading=this.items.length===0;this.error=false;try{const r=await fetch('{{ route('notifications.feed') }}',{headers:{Accept:'application/json'}});if(!r.ok)throw Error();const d=await r.json();this.unread=d.unread;this.items=d.notifications}catch(e){this.error=true}finally{this.loading=false}},
    async toggle(){this.open=!this.open;if(this.open)await this.load()},
    async markAll(){try{const r=await fetch('{{ route('notifications.read-all') }}',{method:'POST',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,Accept:'application/json'}});if(!r.ok)throw Error();this.unread=0;this.items=this.items.map(i=>({...i,read_at:new Date().toISOString()}))}catch(e){this.error=true}},
    async visit(item){try{const r=await fetch(`/notifications/${item.id}/read`,{method:'POST',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,Accept:'application/json'}});if(r.ok){const d=await r.json();this.unread=d.unread;item.read_at=new Date().toISOString();if(d.url)window.location=d.url}}catch(e){this.error=true}},
    tone(type){return {low_stock:'bg-amber-100 text-amber-700',out_of_stock:'bg-rose-100 text-rose-600',stock_in:'bg-emerald-100 text-emerald-700',stock_out:'bg-sky-100 text-sky-700',aging_stock:'bg-amber-100 text-amber-700'}[type]||'bg-slate-100 text-slate-600'}
}}
</script>
