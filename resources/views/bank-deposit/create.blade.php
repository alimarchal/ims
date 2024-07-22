<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            {{ __('Create New Bank Deposit') }}
        </h2>

        <div class="flex justify-center items-center float-right">
            <a href="{{ route('bank-deposit.index') }}"
               class="inline-flex items-center px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 focus:bg-blue-700 active:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                Back
            </a>
        </div>

    </x-slot>




    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-6 lg:p-8 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">

                    <form method="POST" action="{{ route('bank-deposit.store') }}" enctype="multipart/form-data">
                        <x-validation-errors class="mb-4 mt-4" />
                        <x-status-message class="mb-4" />
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mt-4">




                            <div>
                                <x-label for="branch_id" class="mb-1" value="{{ __('Branch') }}" :required="true" />
                                <select name="branch_id" id="branch_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a branch</option>
                                    @foreach (\App\Models\Branch::where('status','active')->get() as $branch)
                                        <option value="{{ $branch->id }}" >{{ $branch->branch_custom_code }}</option>
                                    @endforeach
                                </select>
                            </div>



                            <div>
                                <x-label for="bank_name" class="mb-1" value="{{ __('Bank Name') }}" :required="true" />
                                <select name="bank_name" id="bank_name" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a branch</option>
                                    @foreach($bankAccounts as $account)
                                        <option value="{{ $account['bank_name'] }}">{{ $account['bank_name'] }} ({{ $account['account_number'] }})</option>
                                    @endforeach
                                </select>
                            </div>


                            <div>
                                <x-label for="account_number" class="mb-1" value="{{ __('Account No') }}" :required="true" />
                                <select name="account_number" id="account_number" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a branch</option>
                                    @foreach($bankAccounts as $account)
                                        <option value="{{ $account['account_number'] }}">{{ $account['account_number'] }}</option>
                                    @endforeach
                                </select>
                            </div>


                            <div>
                                <x-label for="deposit_date" value="{{ __('Deposit Date') }}"  :required="true"/>
                                <x-input id="deposit_date" class="block mt-1 w-full" max="{{ date('Y-m-d') }}" type="date" name="deposit_date" :value="old('date')" required autocomplete="false"/>
                            </div>



                            <div>
                                <x-label for="amount" value="{{ __('Amount') }}"  :required="true"/>
                                <x-input id="amount" class="block mt-1 w-full" min="1" type="number" name="amount" :value="old('amount')" required autocomplete="false"/>
                            </div>


                            <div>
                                <x-label for="deposit_type" class="mb-1" value="{{ __('Deposit Type') }}" :required="true" />
                                <select name="deposit_type" id="deposit_type" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="Cash">Cash</option>
                                    <option value="Cheque">Cheque</option>
                                    <option value="Online Transfer">Online Transfer</option>
                                </select>
                            </div>



                            <div>
                                <x-label for="instrument_number" value="{{ __('Receipt No') }}"/>
                                <x-input id="instrument_number" class="block mt-1 w-full" type="text" name="instrument_number" :value="old('instrument_number')" required autocomplete="instrument_number"/>
                            </div>





                            <div>
                                <x-label for="scanned_receipts"  value="{{ __('Receipt (Scanned Copy)') }}" :required="false"/>
                                <input type="file" id="scanned_receipts" name="scanned_receipts">
                            </div>





                        </div>


                        <div class="flex items-center justify-end mt-4">

                            <x-button class="ml-4">
                                {{ __('Save Record') }}
                            </x-button>
                        </div>
                    </form>


                </div>
            </div>
        </div>
    </div>
</x-app-layout>
