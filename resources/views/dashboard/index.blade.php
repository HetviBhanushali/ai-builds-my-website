@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-bold">Welcome, {{ Auth::user()->name }}</h1>
    <a href="{{ route('businesses.create') }}"
       class="bg-blue-600 text-white rounded px-4 py-2 hover:bg-blue-700">
        Add business
    </a>
</div>

<h2 class="text-lg font-semibold mb-3">Your businesses</h2>

@forelse ($businesses as $business)
    <a href="{{ route('businesses.show', $business->id) }}"
       class="block bg-white rounded shadow p-4 mb-3 hover:bg-gray-50">
        <p class="font-semibold">{{ $business->name }}</p>
        <p class="text-sm text-gray-500">{{ $business->city ?? 'City not provided' }}</p>
    </a>
@empty
    <div class="bg-white rounded shadow p-8 text-center text-gray-500">
        You haven't added any businesses yet.
    </div>
@endforelse
@endsection