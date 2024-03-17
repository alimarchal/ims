<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Create New User') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-6 lg:p-8 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">
                    <!-- resources/views/users/create.blade.php -->
                    <x-validation-errors class="mb-4"/>
                    <form method="POST" action="{{ route('users.store') }}">
                        @csrf

                        <div>
                            <div>
                                <x-label for="name" value="{{ __('Name') }}"/>
                                <x-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name"/>
                            </div>

                            <div class="mt-4">
                                <x-label for="username" value="{{ __('Username') }}"/>
                                <x-input id="username" class="block mt-1 w-full" type="text" name="username" :value="old('username')" required autofocus autocomplete="username"/>
                            </div>

                            <div class="mt-4">
                                <x-label for="email" value="{{ __('Email') }}"/>
                                <x-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username"/>
                            </div>
                        </div>


                        <div class="mt-4">
                            <x-label for="role" value="{{ __('Role') }}"/>
                            <select name="role" id="role" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a role</option>
                                @foreach ($roles as $id => $name)
                                    <option value="{{ $id }}" {{ old('role') == $id ? 'selected' : '' }}>{{ ucwords($name) }}</option>
                                @endforeach
                            </select>
                        </div>


                        <div class="mt-4">
                            <x-label for="branch_id" value="{{ __('Branch') }}"/>
                            <select name="branch_id" id="branch_id" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a branch</option>
                                @foreach (\App\Models\Branch::where('status','active')->get() as $branch)
                                    <option value="{{ $branch->id }}" {{ old('branch_id') == $branch->id ? 'selected' : '' }}>{{ ucwords($branch->name) }}</option>
                                @endforeach
                            </select>
                        </div>


                        <div class="mt-4">
                            <x-label for="password" value="{{ __('Password (Min 9 Character)') }}"/>
                            <x-input id="password" class="block mt-1 w-full"  minlength="9" type="password" name="password" required autocomplete="new-password"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="password_confirmation" value="{{ __('Confirm Password (Min 9 Character)') }}"/>
                            <x-input id="password_confirmation" class="block mt-1 w-full"  minlength="9" type="password" name="password_confirmation" required autocomplete="new-password"/>
                        </div>


                        <div class="flex items-center justify-end mt-4">

                            <x-button class="ml-4">
                                {{ __('Create New User') }}
                            </x-button>
                        </div>
                    </form>


                </div>
            </div>
        </div>
    </div>
</x-app-layout>
