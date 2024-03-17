<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Edit Branch') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <x-status-message class="mb-4"/>
                <div class="p-4 lg:p-4 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">




                    {{-- Assuming you're passing a $branch model instance to the view --}}
                    <form method="POST" action="{{ route('course.update', $branch->id) }}">
                        @csrf
                        @method('PUT') {{-- Method spoofing for PUT request --}}

                        {{-- Branch Custom Code --}}
                        <div>
                            <x-label for="branch_custom_code" :value="__('Branch Custom Code')"/>
                            <x-input id="branch_custom_code" class="block mt-1 w-full" type="text" name="branch_custom_code" :value="old('branch_custom_code', $branch->branch_custom_code)" autofocus autocomplete="branch_custom_code"/>
                        </div>

                        {{-- Name --}}
                        <div class="mt-4">
                            <x-label for="name" :value="__('Name')"/>
                            <x-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name', $branch->name)" autocomplete="name"/>
                        </div>

                        {{-- Acronym --}}
                        <div class="mt-4">
                            <x-label for="acronym" :value="__('Acronym')"/>
                            <x-input id="acronym" class="block mt-1 w-full" type="text" name="acronym" :value="old('acronym', $branch->acronym)" autocomplete="acronym"/>
                        </div>

                        {{-- Sub Company Name --}}
                        <div class="mt-4">
                            <x-label for="sub_company_name" :value="__('Sub Company Name')"/>
                            <x-input id="sub_company_name" class="block mt-1 w-full" type="text" name="sub_company_name" :value="old('sub_company_name', $branch->sub_company_name)" autocomplete="sub_company_name"/>
                        </div>

                        {{-- Short Name --}}
                        <div class="mt-4">
                            <x-label for="short_name" :value="__('Short Name')"/>
                            <x-input id="short_name" class="block mt-1 w-full" type="text" name="short_name" :value="old('short_name', $branch->short_name)" maxlength="10" autocomplete="short_name"/>
                        </div>

                        {{-- Telephone --}}
                        <div class="mt-4">
                            <x-label for="telephone" :value="__('Telephone')"/>
                            <x-input id="telephone" class="block mt-1 w-full" type="text" name="telephone" :value="old('telephone', $branch->telephone)" maxlength="20" autocomplete="telephone"/>
                        </div>

                        {{-- Cell Phone --}}
                        <div class="mt-4">
                            <x-label for="cell_phone" :value="__('Cell Phone')"/>
                            <x-input id="cell_phone" class="block mt-1 w-full" type="text" name="cell_phone" :value="old('cell_phone', $branch->cell_phone)" maxlength="20" autocomplete="cell_phone"/>
                        </div>

                        {{-- City --}}
                        <div class="mt-4">
                            <x-label for="city" :value="__('City')"/>
                            <x-input id="city" class="block mt-1 w-full" type="text" name="city" :value="old('city', $branch->city)" autocomplete="city"/>
                        </div>

                        {{-- Address --}}
                        <div class="mt-4">
                            <x-label for="address" :value="__('Address')"/>
                            <textarea id="address" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full" name="address" autocomplete="address">{{ old('address', $branch->address) }}</textarea>
                        </div>

                        {{-- Country --}}
                        <div class="mt-4">
                            <x-label for="country" :value="__('Country')"/>
                            <x-input id="country" class="block mt-1 w-full" type="text" name="country" :value="old('country', $branch->country)" autocomplete="country"/>
                        </div>

                        {{-- Status --}}
                        <div class="mt-4">
                            <x-label for="status" :value="__('Status')"/>
                            <select name="status" id="status" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a status</option>
                                <option value="active" @selected(old('status', $branch->status) == 'active')>Active</option>
                                <option value="inactive" @selected(old('status', $branch->status) == 'inactive')>Inactive</option>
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
