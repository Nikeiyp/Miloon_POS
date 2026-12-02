@extends('layouts.app')

@section('title', 'Masuk — MILOON POS')

@section('content')
<main class="flex min-h-screen items-center justify-center p-6">
    <div class="w-full max-w-sm rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
        <div class="mb-6">
            <h1 class="text-xl font-bold tracking-tight">MILOON POS</h1>
            <p class="text-sm text-slate-500">Masuk untuk melanjutkan</p>
        </div>

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20">
                @error('email')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20">
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" class="rounded border-slate-300">
                Ingat saya
            </label>

            <button type="submit"
                    class="w-full rounded-xl bg-brand-500 py-2.5 text-sm font-semibold text-white hover:bg-brand-600">
                Masuk
            </button>
        </form>

        @env('local')
            <div class="mt-6 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">
                <p class="mb-1 font-semibold text-slate-600">Akun demo</p>
                <p>Owner: owner@miloon.test / password</p>
                <p>Admin: admin@miloon.test / password</p>
            </div>
        @endenv
    </div>
</main>
@endsection