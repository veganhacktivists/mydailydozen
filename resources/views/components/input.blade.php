{{-- An array posted in place of text comes back through old() and can't be printed --}}
<input {{ $attributes->filter(fn ($value) => ! is_array($value))->class('border-gray-300 border focus:border-pine-600 focus:outline-hidden focus:ring-2 focus:ring-pine-500/40 rounded-md shadow-xs disabled:cursor-not-allowed disabled:bg-gray-200 px-3 py-2')->merge(['type' => 'text']) }} />
