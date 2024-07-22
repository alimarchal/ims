<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            {{ __('New Transaction') }}
        </h2>

        <div class="flex justify-center items-center float-right">


            <a href="{{ route('transactions.index') }}" class="flex items-center px-4 py-2 hover:text-white text-black bg-white border rounded-lg focus:outline-none hover:mc-bg-blue transition-colors duration-200 transform ml-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/>
                </svg>
            </a>

        </div>

    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-6 lg:p-8 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">

                    <form method="POST" action="{{ route('transactions.store') }}" enctype="multipart/form-data">
                        <x-validation-errors class="mb-4 mt-4" />
                        <x-status-message class="mb-4" />
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mt-4">


                            <div>
                                <x-label for="branch_id" class="mb-1" value="{{ __('Branch') }}" :required="true" />
                                <select name="branch_id" id="branch_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a branch</option>
                                    @foreach (\App\Models\Branch::where('status','active')->get() as $branch)
                                        <option value="{{ $branch->id }}" {{ old('branch_id') == $branch->id ? 'selected' : '' }} @if(!empty(Auth::user()->branch_id)) @if(Auth::user()->branch_id == $branch->id) selected @endif @endif>{{ $branch->branch_custom_code }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <x-label for="account_category_id" class="mb-1" value="{{ __('Account Category') }}" :required="true" />
                                <select name="account_category_id" id="account_category_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select an account category</option>
                                    @foreach (\App\Models\AccountCategory::all() as $acid)
{{--                                        <option value="{{ $acid->id }}" {{ old('account_category_id') == $acid->id ? 'selected' : '' }} @if(!empty(Auth::user()->branch_id)) @if(Auth::user()->branch_id == $acid->id) selected @endif @endif>{{ $acid->name }}</option>--}}
                                        <option value="{{ $acid->id }}" >{{ $acid->name }} -- {{ $acid->category_type }}</option>
                                    @endforeach
                                </select>
                            </div>


                            <div>
                                <x-label for="teacher_id" class="mb-1 font-extrabold text-black" value="{{ __('Teacher Name (If Its Salary Leave Blank If Not)') }}" :required="true" />
                                <select name="teacher_id" id="teacher_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">None</option>
                                    @foreach (\App\Models\User::where('status','active')->get() as $user)
                                        <option value="{{ $user->id }}" >{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>


                            <div>
                                <x-label for="description" value="{{ __('Description') }}"  :required="true"/>
                                <x-input id="description" class="block mt-1 w-full" type="text" name="description" :value="old('description')" required autocomplete="description"/>
                            </div>


                            <div>
                                <x-label for="instrument_number" value="{{ __('Instrument Number') }}"/>
                                <x-input id="instrument_number" class="block mt-1 w-full" type="text" name="instrument_number" :value="old('instrument_number')" required autocomplete="instrument_number"/>
                            </div>


                            <div>
                                <x-label for="amount" value="{{ __('Amount') }}"  :required="true"/>
                                <x-input id="amount" class="block mt-1 w-full" min="1" type="number" name="amount" :value="old('amount')" required autocomplete="false"/>
                            </div>


                            <div>
                                <x-label for="scanned_receipts"  value="{{ __('Any Attachment (Scanned Copy)') }}" :required="false"/>
                                <input type="file" id="scanned_receipts" name="scanned_receipts">
                            </div>





                        </div>


                        <div class="flex items-center justify-end mt-4">

                            <x-button class="ml-4" >
                                {{ __('Save Transaction') }}
                            </x-button>
                        </div>
                    </form>


                </div>
            </div>
        </div>
    </div>
</x-app-layout>
