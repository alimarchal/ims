<x-app-layout>
    @push('header')
        <link rel="stylesheet" href="{{ url('jsandcss/daterangepicker.min.css') }}">
        {{--        <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700;400italic;700italic&display=swap" rel="stylesheet">--}}
        {{--        <script src="{{ url('jsandcss/jquery-3.6.0.min.js') }}"></script>--}}
        <script src="{{ url('jsandcss/moment.min.js') }}"></script>
        <script src="{{ url('jsandcss/knockout-3.5.1.js') }}" defer></script>
        <script src="{{ url('jsandcss/daterangepicker.min.js') }}" defer></script>


    @endpush
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            {{ __('Transactions History') }}
        </h2>

        <div class="flex justify-center items-center float-right">

            <button id="toggle"
                    class="inline-flex items-center ml-2 px-4 py-2 bg-purple-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-700 focus:bg-purple-700 active:bg-purple-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75"/>
                </svg>
                Search
            </button>

            <a href="{{ route('transactions.create') }}"
               class="flex items-center px-4 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 transform dark:text-gray-200 dark:border-gray-200  dark:hover:bg-gray-700 ml-2">
                <svg data-slot="icon" fill="none" class="h-6 w-6" stroke-width="1.5" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"></path>
                </svg>
            </a>



            <a href="{{ route('settings') }}" class="flex items-center px-4 py-2 hover:text-white text-black bg-white border rounded-lg focus:outline-none hover:mc-bg-blue transition-colors duration-200 transform ml-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/>
                </svg>
            </a>


        </div>
    </x-slot>


        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg" id="filters" style="display: none">
                <div class="p-6">
        <form method="GET" action="{{ route('transactions.index') }}">
            <div class="mt-1 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Admission No -->
                <div>
                    <x-label for="id" value="{{ __('Transaction Unique ID (TUID)') }}"/>
                    <x-input id="id" class="block mt-1 w-full" type="text" name="filter[id]" value="{{ request('filter.id') }}"/>
                </div>


{{--                <!-- First Name -->--}}
{{--                <div>--}}
{{--                    <x-label for="transaction_date" value="{{ __('Transaction Date') }}"/>--}}
{{--                    <x-input id="transaction_date" class="block mt-1 w-full" type="date" name="filter[transaction_date]" value="{{ request('filter.transaction_date') }}"/>--}}
{{--                </div>--}}



                <div>
                    <x-label for="user_id" value="{{ __('User') }}" class="mb-0.5"/>
                    <select name="filter[user_id]" id="user_id"  class=" border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a user </option>
                        @foreach(\App\Models\User::all() as $user)
                            <option value="{{ $user->id }}" {{ request('filter.user_id') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-label for="date_range" value="{{ __('Date Range') }}" :required="false"/>
                    <x-input class="block mt-0.5 w-full" type="text" readonly name="filter[starts_between]" id="date_range"/>
                </div>



                <div>
                    <x-label for="branch_id" value="{{ __('Branch') }}"/>
                    <select name="filter[branch_id]" id="branch_id" class=" border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a branch</option>
                        @foreach (\App\Models\Branch::all() as $branch)
                            <option value="{{ $branch->id }}" {{ request('filter.branch_id') == $branch->id ? 'selected' : '' }}>
                                {{ $branch->branch_custom_code }}
                            </option>
                        @endforeach
                    </select>
                </div>

{{--                <div>--}}
{{--                    <x-label for="account_id" value="{{ __('Account') }}"/>--}}
{{--                    <select name="filter[account_id]" id="account_id" class=" border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">--}}
{{--                        <option value="">Select an account</option>--}}
{{--                        @foreach (\App\Models\Account::all() as $account)--}}
{{--                            <option value="{{ $account->id }}" {{ request('filter.account_id') == $account->id ? 'selected' : '' }}>--}}
{{--                                {{ $account->account_name }}--}}
{{--                            </option>--}}
{{--                        @endforeach--}}
{{--                    </select>--}}
{{--                </div>--}}


                <div>
                    <x-label for="account_category_id" value="{{ __('Account Category') }}"/>
                    <select name="filter[account_category_id]" id="account_category_id" class=" border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a account category</option>
                        @foreach (\App\Models\AccountCategory::all() as $account)
                            <option value="{{ $account->id }}" {{ request('filter.account_category_id') == $account->id ? 'selected' : '' }}>
                                {{ $account->name }}
                            </option>
                        @endforeach
                    </select>
                </div>








                <div>
                    <x-label for="transaction_type" value="{{ __('Transaction Type') }}"/>
                    <select name="filter[transaction_type]" id="transaction_type" class=" border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a transaction type</option>
                        @foreach (\App\Models\Branch::all() as $branch)
                            <option value="credit" {{ request('filter.transaction_type') == 'credit' ? 'selected' : '' }}>
                                Credit
                            </option>

                            <option value="debit" {{ request('filter.transaction_type') == 'debit' ? 'selected' : '' }}>
                                Debit
                            </option>
                        @endforeach
                    </select>
                </div>


            </div>

            <div class="mt-4">
                <x-button class="bg-indigo-500 text-white">
                    {{ __('Apply Filters') }}
                </x-button>
            </div>
        </form>
                </div>
            </div>
        </div>


    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl print:shadow-none sm:rounded-lg">
                <x-validation-errors class="mb-4 mt-4"/>
                <x-status-message class="mb-4"/>
                @if($transaction->isNotEmpty())
                    @php $last_balance = 0; @endphp
                    <div class="relative overflow-x-auto rounded-lg ">
                        <table class="min-w-max w-full table-auto">
                            <thead>
                            <tr class="bg-gray-200 text-white print:text-black print:bg-none mc-bg-blue uppercase text-sm">
                                <th class="py-2 px-2 text-center"><abbr title="UserID - Branch ID - Student ID - Invoice ID">UBT</abbr></th>
                                <th class="py-2 px-2 text-center">Transaction Date</th>
                                <th class="py-2 px-2 text-center">Executed</th>
                                <th class="py-2 px-2 text-center">description</th>
                                <th class="py-2 px-2 text-center">INST NO</th>
                                <th class="py-2 px-2 text-center">Category</th>
{{--                                <th class="py-2 px-2 text-center">Type</th>--}}
                                <th class="py-2 px-2 text-center">Debit</th>
                                <th class="py-2 px-2 text-center">Credit</th>
                                <th class="py-2 px-2 text-right">balance</th>
                                <th class="py-2 px-2 text-right">

                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"></path>
                                        </svg>

                                </th>
                            </tr>
                            </thead>
                            @foreach($transaction as $trs)
                                <tbody class="text-black text-md leading-normal ">
                                <tr class="border-b border-gray-200 hover:bg-gray-100">
                                    <td class="py-1 px-2 text-center">
                                        {{ $trs->user_id . '-' . $trs->branch_id. '-' .$trs->id }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ \Carbon\Carbon::parse($trs->transaction_date)->format('d-M-y') }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ \App\Models\User::find($trs->user_id)?->name }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $trs->description }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $trs->instrument_number }}
                                    </td>


                                    <td class="py-1 px-2 text-center">
                                        {{ \App\Models\AccountCategory::find($trs->account_category_id)->name }} - {{ \App\Models\AccountCategory::find($trs->account_category_id)->category_type }}
                                    </td>

{{--                                    <td class="py-1 px-2 text-center">--}}
{{--                                        --}}
{{--                                    </td>--}}

                                    <td class="py-1 px-2 text-center">
                                        @if($trs->transaction_type == "debit")
                                            {{ number_format(abs($trs->amount),2) }}
                                        @endif
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        @if($trs->transaction_type == "credit")
                                            {{ number_format(abs($trs->amount),2) }}
                                        @endif
                                    </td>

                                    <td class="py-1 px-2 text-right">
                                        {{ number_format($trs->balance,2) }}
                                        @php $last_balance = $trs->balance; @endphp
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        @if(!empty($trs->path_attachment))
                                            <a href="{{ \Illuminate\Support\Facades\Storage::url($trs->path_attachment) }}" download="" class="inline-block mr-1">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"></path>
                                                </svg>
                                            </a>
                                        @endif

                                    </td>

                                </tr>
                                </tbody>
                            @endforeach

                            <tfoot class="text-black text-md leading-normal ">
                            <tr class="border-b border-gray-200 hover:bg-gray-100">

                                <td class="py-1 px-2 text-right font-extrabold">

                                </td>

                                <td class="py-1 px-2 text-right font-extrabold" colspan="5">
                                    Total:
                                </td>


                                <td class="py-1 px-2 text-center font-extrabold">
                                    {{ number_format(abs($transaction->where('transaction_type','debit')->sum('amount')),2) }}
                                </td>

                                <td class="py-1 px-2 text-center font-extrabold">
                                    {{ number_format(abs($transaction->where('transaction_type','credit')->sum('amount')),2) }}
                                </td>


                                <td class="py-1 px-2 text-right font-extrabold">
                                    {{ number_format($last_balance,2) }}
                                </td>


                                <td class="py-1 px-2 text-right font-extrabold">

                                </td>



                            </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @push('modals')
        <script>

            $(document).ready(function () {

                $("#date_range").daterangepicker({
                    minDate: moment().subtract(10, 'years'),
                    orientation: 'left',
                    callback: function (startDate, endDate, period) {
                        $(this).val(startDate.format('L') + ' – ' + endDate.format('L'));
                    }
                });
            });


            const targetDiv = document.getElementById("filters");
            const btn = document.getElementById("toggle");
            btn.onclick = function () {
                if (targetDiv.style.display !== "none") {
                    targetDiv.style.display = "none";

                } else {
                    targetDiv.style.display = "block";
                    // btn.innerHTML = "Hide";
                }
            };

            function redirectToLink(url) {
                window.location.href = url;
            }

        </script>
    @endpush

</x-app-layout>
