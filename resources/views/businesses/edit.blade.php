@extends('layouts.app')

@section('title', 'Edit business')

@section('content')
<div class="max-w-xl mx-auto bg-white p-6 rounded shadow">
    <h1 class="text-2xl font-bold mb-4">Edit business</h1>

    <form method="POST" action="{{ route('businesses.update', $business->id) }}" class="space-y-4">
        @csrf
        {{-- Browsers can only send GET and POST. This hidden field makes Laravel treat it as PUT. --}}
        @method('PUT')
        @include('businesses._form')

        <div class="flex items-center gap-4">
            <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2 hover:bg-blue-700">
                Save changes
            </button>
            <a href="{{ route('businesses.show', $business->id) }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
        </div>
    </form>
</div>
@endsection