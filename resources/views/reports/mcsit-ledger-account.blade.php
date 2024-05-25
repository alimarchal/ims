<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            {{ __('MCSIT LEDGER ACCOUNT') }}
        </h2>
        <div class="flex justify-center items-center float-right">

            <button  id="toggle" class="inline-flex items-center ml-2 px-4 py-2 bg-purple-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-700 focus:bg-purple-700 active:bg-purple-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                </svg>
                Search
            </button>

        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 bg-white p-4 mt-6 shadow-lg rounded-lg" style="display: none" id="filters">
        <form method="GET" action="{{ route('reports.student_fees_schedules') }}">
            <div class="mt-1 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">



                <div>
                    <x-label for="branch_id" value="{{ __('Branch') }}" />
                    <select name="filter[branch_id]" id="branch_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a branch</option>
                        @foreach (\App\Models\Branch::all() as $branch)
                            <option value="{{ $branch->id }}" {{ request('filter.branch_id') == $branch->id ? 'selected' : '' }}>
                                {{ $branch->branch_custom_code }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Start Date -->
                <div>
                    <x-label for="start_date" value="{{ __('Fee Issue Start Date') }}"/>
                    <x-input id="start_date" class="block mt-1 w-full" type="date" name="start_date" value="{{ request('start_date') }}"/>
                </div>

                <!-- End Date -->
                <div>
                    <x-label for="end_date" value="{{ __('Fee Issue End Date') }}"/>
                    <x-input id="end_date" class="block mt-1 w-full" type="date" name="end_date" value="{{ request('end_date') }}"/>
                </div>

            </div>

            <div class="mt-4">
                <x-button class="bg-indigo-500 text-white">
                    {{ __('Apply Filters') }}
                </x-button>
            </div>
        </form>
    </div>
    {{-- Existing table for fee schedules --}}

    <div class="py-6">
        <div class="max-w-8xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden ">
                <div class="relative overflow-x-auto rounded-lg ">

                    <table class="table-auto w-full mb-4 mt-4" >

                        <tbody>
                        <tr>
                            <td style="width: 20%">
                                <div style="margin: auto;">
{{--                                    <img src="/storage/logo-and-icon/android-chrome-192x192.png" alt="Internee Picture" style=" border: 1px solid #000; margin: auto; width: 100px">--}}
                                </div>
                            </td>
                            <td style="width: 60%">
                                <p class="text-center font-bold uppercase " style=" font-size: 13px;">MOON CREATIONS SCHOOL OF INFORMATION TECHNOLOGY </p>
                                <p class="text-center capitalize font-extrabold text-black" style="font-size: 12px;">MCSIT LEDGER ACCOUNT</p>
                                <p class="text-center capitalize font-extrabold text-black" style="font-size: 12px;">For the Month of {{ \Carbon\Carbon::parse($start_date)->format('M') }}</p>
                                <p class="text-center capitalize font-extrabold text-black" style="font-size: 12px;">Branch Code: MC-0001<br></p>
                            </td>
                            <td style="width: 20%; text-align: center;">
                                <div style="float: right; margin-right: 10%;">
                                    <!--?xml version="1.0" standalone="no"?-->
                                </div>
                            </td>
                        </tr>
                        </tbody></table>


                    <x-status-message class="ml-4 mt-4"/>
                    <x-validation-errors class="ml-4 mt-4"/>

                    {{-- Financial Data Display --}}
{{--                    <h2 class="text-xl font-bold my-4">Daily Financial Summary</h2>--}}
                    <table class="table-auto w-full border-collapse border border-black" style="font-size: 14px!important;">
                        <thead  >
                        <tr class="border-black">
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">Date</th>
                            <th class="border-black border px-4 py-2 text-center" colspan="{{ count($incomeCategories) }}">Income</th>
                            <th class="border-black border px-4 py-2 text-center" colspan="{{ count($expenseCategories) }}">Expenses</th>
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">Bank Deposits</th>
{{--                            <th class="border-black border px-4 py-2 text-center">P & L</th>--}}
                        </tr>
                        <tr class="border-black  ">
                            @foreach ($incomeCategories as $category)
                                <th class="border-black border px-2 py-1 text-center">{{ $category->name }}</th>
                            @endforeach
                            @foreach ($expenseCategories as $category)
                                <th class="border-black border px-2 py-1 text-center">{{ $category->name }}</th>
                            @endforeach
{{--                            <td class="border-black border px-4 py-2 text-center">—</td>--}}
{{--                            <td class="border-black border px-4 py-2 text-center">—</td>--}}
                        </tr>
                        </thead>
                        <tbody class="text-black font-light">
                        @foreach ($data as $date => $info)
                            <tr class="border-black hover:bg-gray-100">
                                <td class="border-black border px-2 py-1 text-center">{{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}</td>
                                @foreach ($incomeCategories as $category)
                                    <td class="border-black border px-2 py-1 text-center">{{ number_format($info['Income'][$category->id], 2) }}</td>
                                @endforeach
                                @foreach ($expenseCategories as $category)
                                    <td class="border-black border px-2 py-1 text-center">{{ number_format(abs($info['Expenses'][$category->id]), 2) }}</td>
                                @endforeach
                                <td class="border-black border px-2 py-1 text-center">{{ number_format($info['Bank Deposits'], 2) }}</td>
{{--                                <td class="border-black border px-4 py-2 text-center">{{ number_format($info['P & L'], 2) }}</td>--}}
                            </tr>
                        @endforeach
                        </tbody>

                        <tfoot>
                        <tr class="border-black font-extrabold">
                            @php $income = 0; $expense = 0; $profit_and_loss = 0; $bd = 0 @endphp
                            <td class="border-black border px-4 py-2 text-center">Total</td>
                            @foreach ($incomeCategories as $category)
                                <td class="border-black border px-2 py-1 text-center">
                                    {{ number_format(\App\Models\Transaction::where('account_category_id', $category->id)->whereBetween('transaction_date',[$start_date->format('Y-m-d'),$end_date->format('Y-m-d')])->sum('amount'),2) }}
                                    @php $income = $income +  \App\Models\Transaction::where('account_category_id', $category->id)->whereBetween('transaction_date',[$start_date->format('Y-m-d'),$end_date->format('Y-m-d')])->sum('amount'); @endphp
                                </td>
                            @endforeach
                            @foreach ($expenseCategories as $category)
                                <td class="border-black border px-2 py-1 text-center">
                                    {{ number_format(abs(\App\Models\Transaction::where('account_category_id', $category->id)->whereBetween('transaction_date',[$start_date->format('Y-m-d'),$end_date->format('Y-m-d')])->sum('amount')),2) }}
                                    @php $expense = $expense + \App\Models\Transaction::where('account_category_id', $category->id)->whereBetween('transaction_date',[$start_date->format('Y-m-d'),$end_date->format('Y-m-d')])->sum('amount'); @endphp
                                </td>
                            @endforeach
                            <td class="border-black border px-2 py-1 text-center">
                                {{ number_format(\App\Models\BankDeposit::whereBetween('deposit_date',[$start_date->format('Y-m-d'),$end_date->format('Y-m-d')])->sum('amount'),2) }}
                                @php $bd = \App\Models\BankDeposit::whereBetween('deposit_date',[$start_date->format('Y-m-d'),$end_date->format('Y-m-d')])->sum('amount'); @endphp
                            </td>
                        </tr>
                        </tfoot>


                    </table>
                    <style>
                        @media print {
                            body * {
                                visibility: hidden;
                            }
                            .bg-white, .bg-white * {
                                visibility: visible;
                            }
                            .bg-white {
                                position: absolute;
                                left: 0;
                                top: 0;
                                width: 100%;
                            }
                        }
                    </style>


                    {{-- Monthly Totals --}}
                    <div class="p-4 rounded-lg font-extrabold">
                        <h3 class="font-extrabold text-lg underline">TOTAL INCOME & EXPENCES</h3>

                        <table class="table-auto " style="font-size: 14px!important;">
                            <tr class="border-black">
                                <td class=" px-2 py-0.5 text-left">Total Income:</td>
                                <td class=" px-2 py-0.5 text-right">{{ number_format($income,2) }}</td>
                            </tr>
                            <tr class="border-black">
                                <td class=" px-2 py-0.5 text-left">Total Expenses:</td>
                                <td class=" px-2 py-0.5 text-right">{{ number_format(abs($expense),2) }}</td>
                            </tr>
                            <tr class="border-black">
                                <td class=" px-2 py-0.5 text-left">Profit & Loss:</td>
                                <td class=" px-2 py-0.5 text-right">{{ number_format($income - abs($expense),2) }}</td>
                            </tr>
                        </table>
                    </div>

                </div>
            </div>
        </div>
    </div>

    @push('modals')
        <script>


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



            // Ajax Code For Timing

            $(document).ready(function() {
                $('#branch_id').change(function() {
                    var branchId = $(this).val();
                    // Clear existing options
                    $('#institute_class_id').html('<option value="">Select Lab/Class</option>');
                    $('#institute_class_time_id').html('<option value="">Select Class Time</option>');


                    if (branchId) {
                        // AJAX request to get labs/classes based on branch
                        $.ajax({
                            url: '/get-labs/' + branchId,
                            type: 'GET',
                            dataType: 'json',
                            success: function(response) {
                                response.forEach(function(lab) {
                                    $('#institute_class_id').append('<option value="' + lab.id + '">' + lab.name + '</option>');
                                });
                            },
                            error: function() {
                                alert('Error loading labs/classes.');
                            }
                        });

                        // Change handler for the lab/class dropdown to load times
                        $('#institute_class_id').change(function() {
                            var classId = $(this).val();
                            $('#institute_class_time_id').html('<option value="">Select Class Time</option>');

                            if (classId) {
                                $.ajax({
                                    url: '/get-class-times/' + classId,
                                    type: 'GET',
                                    dataType: 'json',
                                    success: function(response) {
                                        response.forEach(function(time) {

                                            // Create Date objects from the start_time and end_time strings
                                            var startTime = new Date(time.start_time);
                                            var endTime = new Date(time.end_time);

                                            // Format start time
                                            var startHours = startTime.getHours();
                                            var startAmPm = startHours >= 12 ? 'PM' : 'AM';
                                            startHours = startHours % 12;
                                            startHours = startHours ? startHours : 12; // the hour '0' should be '12'
                                            var displayStartTime = startHours + startAmPm;

                                            // Format end time
                                            var endHours = endTime.getHours();
                                            var endAmPm = endHours >= 12 ? 'PM' : 'AM';
                                            endHours = endHours % 12;
                                            endHours = endHours ? endHours : 12; // the hour '0' should be '12'
                                            var displayEndTime = endHours + endAmPm;

                                            // Format the display string
                                            var displayTimeRange = displayStartTime + ' to ' + displayEndTime;

                                            // Append to the dropdown
                                            $('#institute_class_time_id').append('<option value="' + time.id + '">' + displayTimeRange + '</option>');

                                            //
                                            // $('#institute_class_time_id').append('<option value="' + time.id + '">' + time.start_time + time.end_time + '</option>');
                                        });
                                    },
                                    error: function() {
                                        alert('Error loading class times.');
                                    }
                                });
                            }
                        });
                    }
                });
            });

            // End Ajax Code For Timing


        </script>

    @endpush
</x-app-layout>
