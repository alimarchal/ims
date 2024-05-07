<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Create New Class Room') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-4 lg:p-4 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">

                    <form method="POST" action="{{ route('instituteClass.store') }}">
                        @csrf

                        <div class="mt-2">
                            <x-label for="branch_id" value="{{ __('Branch') }}"/>
                            <select name="branch_id" id="branch_id" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a branch</option>
                                @foreach (\App\Models\Branch::where('status','active')->get() as $branch)
                                    <option value="{{ $branch->id }}" {{ old('branch_id') == $branch->id ? 'selected' : '' }}>{{ ucwords($branch->name) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mt-2">
                            <x-label for="name" value="{{ __('Class Room Name') }}"/>
                            <x-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" autofocus autocomplete="name"/>
                        </div>


                        <div class="mt-2">
                            <x-label for="strength" value="{{ __('Strength') }}"/>
                            <x-input id="strength" class="block mt-1 w-full" type="number" name="strength" :value="old('strength')" autofocus autocomplete="strength"/>
                        </div>

                        <div class="mt-2">
                            <x-label for="status" value="{{ __('Status') }}"/>
                            <select name="status" id="status" required class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a status</option>
                                <option value="1" {{ old('status') == '1' ? 'selected' : '' }}>Active</option>
                                <option value="0" {{ old('status') == '0' ? 'selected' : '' }}>Disable</option>
                            </select>
                        </div>

                        <div class="flex items-center justify-end mt-4">
                            <x-button class="ml-4">
                                {{ __('Submit') }}
                            </x-button>
                        </div>
                    </form>



                </div>
            </div>
        </div>
    </div>
</x-app-layout>
