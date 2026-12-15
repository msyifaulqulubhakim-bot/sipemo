@props([
    'action',
    'resetUrl',
    'statusOptions' => [],
    'placeholder' => 'Cari judul modul, nama penyusun...',
    'showStatus' => true,
])

<!-- Filter & Pencarian -->
<div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-4 sm:mb-6">
    <div class="p-4 sm:p-6">
        <form method="GET" action="{{ $action }}" class="space-y-4">
            <div class="grid grid-cols-1 {{ $showStatus ? 'sm:grid-cols-2 lg:grid-cols-3' : 'sm:grid-cols-3' }} gap-4">
                <!-- Pencarian -->
                <div class="{{ $showStatus ? '' : 'sm:col-span-2' }}">
                    <label for="search" class="block text-sm font-medium text-gray-700 mb-1">Pencarian</label>
                    <input type="text" name="search" id="search" value="{{ request('search') }}"
                        placeholder="{{ $placeholder }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
                </div>

                @if($showStatus)
                <!-- Filter Status -->
                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700 mb-1">Filter Status</label>
                    <select name="status" id="status" class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm">
                        @foreach($statusOptions as $value => $label)
                            <option value="{{ $value }}" {{ (string) request('status', '') === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @endif

                <!-- Submit Buttons -->
                <div class="flex items-end space-x-3">
                    <button type="submit" class="flex-1 px-4 py-2 border border-transparent rounded-md text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 transition">
                        Filter
                    </button>
                    <a href="{{ $resetUrl }}" class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 text-center">
                        Reset
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>
