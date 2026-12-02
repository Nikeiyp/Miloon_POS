@extends('layouts.app')

@section('title', 'POS — MILOON')

@section('content')
    <x-topbar />
    <main class="p-6">
        <h1 class="text-2xl font-bold">Good morning, {{ auth()->user()->name }}</h1>
        <p class="text-sm text-slate-500">Layar POS dibangun di Step 5.</p>
    </main>
@endsection