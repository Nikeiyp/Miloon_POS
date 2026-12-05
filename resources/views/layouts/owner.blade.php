@extends('layouts.app')

@section('content')
@php
    $pendingApprovals = \App\Models\Approval::where('status', 'pending')->count();

    $links = [
        ['Dashboard', 'owner.dashboard', 'owner.dashboard'],
        ['Persetujuan', 'owner.approvals.index', 'owner.approvals.*'],
        ['Produk', 'owner.products.index', 'owner.products.*'],
        ['Kategori', 'owner.categories.index', 'owner.categories.*'],
        ['Topping', 'owner.modifiers.index', 'owner.modifiers.*'],
        ['Inventory', 'owner.inventory.index', 'owner.inventory.*'],
    ];
@endphp
<div class="flex min-h-screen">
    <aside class="sticky top-0 flex h-screen w-60 shrink-0 flex-col border-r border-slate-200 bg-white p-4">
        <div class="mb-6 px-2">
            <p class="text-base font-extrabold leading-none tracking-tight text-brand-500">MILOON</p>
            <p class="text-[10px] font-medium uppercase tracking-wider text-slate-400">Owner · by Arasha</p>
        </div>

        <nav class="space-y-1 text-sm">
            @foreach ($links as [$label, $route, $pattern])
                <a href="{{ route($route) }}"
                   class="flex items-center justify-between rounded-lg px-3 py-2 font-medium {{ request()->routeIs($pattern) ? 'bg-brand-50 text-brand-600' : 'text-slate-600 hover:bg-slate-50' }}">
                    {{ $label }}
                    @if ($route === 'owner.approvals.index' && $pendingApprovals > 0)
                        <span class="rounded-full bg-red-500 px-1.5 text-[11px] font-bold text-white">{{ $pendingApprovals }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="mt-auto border-t border-slate-100 pt-4">
            <p class="px-2 text-sm font-medium">{{ auth()->user()->name }}</p>
            <form method="POST" action="{{ route('logout') }}" class="mt-2">
                @csrf
                <button type="submit" class="w-full rounded-lg border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-50">
                    Keluar
                </button>
            </form>
        </div>
    </aside>

    <main class="min-w-0 flex-1 p-8">
        <div class="mb-6 flex items-center justify-between">
            <h1 class="text-2xl font-bold tracking-tight">@yield('title')</h1>
            @yield('actions')
        </div>

        @if (session('status'))
            <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('status') }}</div>
        @endif

        @error('delete')
            <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</div>
        @enderror

        @error('order')
            <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</div>
        @enderror

        @yield('page')
    </main>
</div>
@endsection