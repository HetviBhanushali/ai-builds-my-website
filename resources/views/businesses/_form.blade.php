{{-- If we were sent here because of a duplicate, link to the existing business. --}}
@if (session('duplicate_id'))
    <div class="rounded bg-yellow-100 text-yellow-800 px-4 py-2 text-sm">
        This business already exists in your account.
        <a href="{{ route('businesses.show', session('duplicate_id')) }}" class="underline">View it</a>
    </div>
@endif

<div>
    <label for="name" class="block text-sm font-medium">Business name</label>
    {{-- old('name', default): the text the user typed, otherwise the saved value (when editing) --}}
    <input id="name" type="text" name="name" value="{{ old('name', $business->name ?? '') }}" required
           class="mt-1 w-full border rounded px-3 py-2">
    @error('name')
        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
    @enderror
</div>

<div>
    <label for="city" class="block text-sm font-medium">City (optional)</label>
    <input id="city" type="text" name="city" value="{{ old('city', $business->city ?? '') }}"
           class="mt-1 w-full border rounded px-3 py-2">
    @error('city')
        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
    @enderror
</div>