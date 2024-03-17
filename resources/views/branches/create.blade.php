<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <x-status-message class="mb-4"/>
                <div class="p-4 lg:p-4 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">




                    <form method="POST" action="{{ route('branch.store') }}">
                        @csrf
                        <div>
                            <x-label for="branch_custom_code" value="{{ __('Branch Custom Code') }}"/>
                            <x-input id="branch_custom_code" class="block mt-1 w-full" type="text" name="branch_custom_code" :value="old('branch_custom_code')" autofocus autocomplete="branch_custom_code"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="name" value="{{ __('Name') }}"/>
                            <x-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" autocomplete="name"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="acronym" value="{{ __('Acronym') }}"/>
                            <x-input id="acronym" class="block mt-1 w-full" type="text" name="acronym" :value="old('acronym')" autocomplete="acronym"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="sub_company_name" value="{{ __('Sub Company Name') }}"/>
                            <x-input id="sub_company_name" class="block mt-1 w-full" type="text" name="sub_company_name" :value="old('sub_company_name')" autocomplete="sub_company_name"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="short_name" value="{{ __('Short Name') }}"/>
                            <x-input id="short_name" class="block mt-1 w-full" type="text" name="short_name" :value="old('short_name')" maxlength="10" autocomplete="short_name"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="telephone" value="{{ __('Telephone') }}"/>
                            <x-input id="telephone" class="block mt-1 w-full" type="text" name="telephone" :value="old('telephone')" maxlength="20" autocomplete="telephone"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="cell_phone" value="{{ __('Cell Phone') }}"/>
                            <x-input id="cell_phone" class="block mt-1 w-full" type="text" name="cell_phone" :value="old('cell_phone')" maxlength="20" autocomplete="cell_phone"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="city" value="{{ __('City') }}"/>
                            <x-input id="city" class="block mt-1 w-full" type="text" name="city" :value="old('city')" autocomplete="city"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="address" value="{{ __('Address') }}"/>
                            <textarea id="address" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full" name="address" :value="old('address')" autocomplete="address"></textarea>
                        </div>

                        <div class="mt-4">
                            <x-label for="country" value="{{ __('Country') }}"/>
                            <x-input id="country" class="block mt-1 w-full" type="text" name="country" :value="old('country')" autocomplete="country"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="status" value="{{ __('Status') }}"/>
                            <select name="status" id="status" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a status</option>
                                <option value="active" {{ old('status') == 'active' ? 'selected' : '' }}>Active</option>
                                <option value="inactive" {{ old('status') == 'inactive' ? 'selected' : '' }}>Inactive</option>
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
