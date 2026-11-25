@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-bold">Welcome, {{ Auth::user()->name }}</h1>
    <span class="text-sm text-gray-500">Adding businesses comes in Phase 4</span>
</div>

<h2 class="text-lg font-semibold mb-3">Your businesses</h2>

{{-- @forelse loops over the list, and @empty runs if the list has no items --}}
@forelse ($businesses as $business)
    <div class="bg-white rounded shadow p-4 mb-3">
        <p class="font-semibold">{{ $business->name }}</p>
        <p class="text-sm text-gray-500">{{ $business->city ?? 'City not provided' }}</p>
    </div>
@empty
    <div class="bg-white rounded shadow p-8 text-center text-gray-500">
        You haven't added any businesses yet.
    </div>
@endforelse
@endsection