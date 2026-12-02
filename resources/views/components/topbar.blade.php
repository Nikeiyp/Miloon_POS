<header class="flex h-16 items-center justify-between border-b border-slate-200 bg-white px-6">
    <div>
        <p class="text-sm font-bold leading-none tracking-tight">MILOON</p>
        <p class="text-[10px] uppercase tracking-wider text-slate-400">by Arasha</p>
    </div>

    <div class="flex items-center gap-3">
        <span class="text-sm text-slate-600">
            {{ auth()->user()->name }} · {{ ucfirst(auth()->user()->role) }}
        </span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                    class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-50">
                Keluar
            </button>
        </form>
    </div>
</header>