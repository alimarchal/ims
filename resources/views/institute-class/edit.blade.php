<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Edit Class Name') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <x-status-message class="mb-4"/>
                <div class="p-4 lg:p-4 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">

                    <form method="POST" action="{{ route('instituteClass.update', $instituteClass->id) }}">
                        @csrf
                        @method('PUT')
                        <div>
                            <x-label for="name" value="{{ __('Class Name') }}"/>
                            <x-input id="name" class="block mt-1 w-full" type="text" name="name"  :value="old('name', $instituteClass->name)" autofocus autocomplete="name"/>
                        </div>

                        <div class="mt-2">
                            <x-label for="strength" value="{{ __('Strength') }}"/>
                            <x-input id="strength" class="block mt-1 w-full" type="text" name="strength"  :value="old('strength', $instituteClass->strength)" autofocus autocomplete="strength"/>
                        </div>

                        <div class="mt-2">
                            <x-label for="status" value="{{ __('Status') }}"/>
                            <select name="status" id="status" required class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a status</option>
                                <option value="1" {{ old('status') == '1' ? 'selected' : '' }} @selected(old('status', $instituteClass->status) == '1')>Active</option>
                                <option value="0" {{ old('status') == '0' ? 'selected' : '' }} @selected(old('status', $instituteClass->status) == '0')>Disable</option>
                            </select>
                        </div>

                        <div class="flex items-center justify-end mt-4">
                            <x-button class="ml-4">
                                {{ __('Update') }}
                            </x-button>
                        </div>
                    </form>


                </div>
            </div>
        </div>
    </div>
</x-app-layout>
