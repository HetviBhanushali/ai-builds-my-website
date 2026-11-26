@extends('layouts.app')

@section('title', 'Add business')

@section('content')
<div class="max-w-xl mx-auto bg-white p-6 rounded shadow">
    <h1 class="text-2xl font-bold mb-4">Add a business</h1>

    <form method="POST" action="{{ route('businesses.store') }}" class="space-y-4">
        @csrf
        @include('businesses._form')

        <div class="flex items-center gap-4">
            <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2 hover:bg-blue-700">
                Create business
            </button>
            <a href="{{ route('dashboard') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</div>
@endsection