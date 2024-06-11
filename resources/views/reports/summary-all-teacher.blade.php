<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            Final Student Summary
        </h2>
        <div class="flex justify-center items-center float-right">

            <button  id="toggle" class="text-center px-4 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 transform dark:text-black dark:border-gray-200 dark:hover:bg-white dark:bg-gray-700 ml-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"  class="h-5 w-5" >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                </svg>

            </button>

            <button onclick="window.print()" class="text-center px-4 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 transform dark:text-black dark:border-gray-200 dark:hover:bg-white dark:bg-gray-700 ml-2" title="Members List">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                </svg>
            </button>

        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 bg-white p-4 mt-6 shadow-lg rounded-lg" style="display: none" id="filters">
        <form method="GET" action="{{ route('reports.mcsit_ledger_account') }}">
            <div class="mt-1 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">



                <div>
                    <x-label for="branch_id" value="{{ __('Branch') }}" />
                    <select name="branch_id" id="branch_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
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
                                <p class="text-center capitalize font-extrabold text-black" style="font-size: 12px;">
                                    @if(!empty($start_date) && !empty($end_date))
                                        For the period {{ \Carbon\Carbon::parse($start_date)->format('M j, Y') }} to {{ \Carbon\Carbon::parse($end_date)->format('M j, Y') }}
                                    @else
                                        For the Month of {{ \Carbon\Carbon::now()->format('M') }}
                                    @endif
                                </p>

                                <p class="text-center capitalize font-extrabold text-black" style="font-size: 12px;">
                                    Branch Code: {{ \App\Models\Branch::find(request('branch_id', 1))?->branch_custom_code }}
                                </p>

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

                    <table class="table-auto w-full border-collapse border border-black" style="font-size: 14px!important;">
                        <thead class="font-bold">
                        <tr class="border-black">
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">Teacher Name</th>
                            <th class="border-black border px-4 py-2 text-center bg-gray-200" colspan="3">Completed Students</th>
                            <th class="border-black border px-4 py-2 text-center" colspan="2">Students</th>
                            <th class="border-black border px-4 py-2 text-center bg-gray-200" colspan="4">Discounted Students</th>
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">Full Fee</th>
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">C.P</th>
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">FT</th>
                            <th class="border-black border px-4 py-2 text-center" rowspan="2">R</th>
                            <th class="border-black border px-4 py-2 text-center" colspan="2">Total</th>
                        </tr>
                        <tr class="border-black">
                            <th class="border-black border px-4 py-2 text-center uppercase">3 Months</th>
                            <th class="border-black border px-4 py-2 text-center uppercase">6 Months</th>
                            <th class="border-black border px-4 py-2 text-center uppercase">1 Year</th>
                            <th class="border-black border px-4 py-2 text-center">New</th>
                            <th class="border-black border px-4 py-2 text-center">Free</th>
                            <td class="border-black border px-4 py-2 text-center">10%</td>
                            <td class="border-black border px-4 py-2 text-center">20%</td>
                            <td class="border-black border px-4 py-2 text-center">50%</td>
                            <td class="border-black border px-4 py-2 text-center">Special</td>
                            <td class="border-black border px-4 py-2 text-center">Boys</td>
                            <td class="border-black border px-4 py-2 text-center">Girls</td>
                        </tr>
                        </thead>
                        <tbody class="text-black font-light">
                        @foreach ($data as $teacherId => $teacherData)
                            @foreach ($teacherData as $teacherName => $info)
                                <tr class="border-black hover:bg-gray-100">
                                    <td class="border-black border px-2 py-1 text-left">{{ $teacherName }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['COMPLETED STUDENTS']['03 MONTHS COMPLETE'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['COMPLETED STUDENTS']['06 MONTHS COMPLETE'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['COMPLETED STUDENTS']['01 YEAR COMPLETE'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['NEW STUDENTS'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['FREE STUDENTS'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['DISCOUNTED STUDENTS']['UP TO 10%'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['DISCOUNTED STUDENTS']['UP TO 20%'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['DISCOUNTED STUDENTS']['UP TO 50%'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['DISCOUNTED STUDENTS']['SPECIAL DISCOUNT'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['FULL FEE'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['CRASH PROGRAM'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['FAST TRACK'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['REGULAR STUDENTS'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['TOTAL BOYS'] }}</td>
                                    <td class="border-black border px-2 py-1 text-center">{{ $info['TOTAL GIRLS'] }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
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

                    <br>


                    {{-- Monthly Totals --}}
{{--                    <div class="p-4 rounded-lg font-extrabold">--}}
{{--                        <h3 class="font-extrabold text-lg underline">TOTAL INCOME & EXPENCES</h3>--}}

{{--                        <table class="table-auto " style="font-size: 14px!important;">--}}
{{--                            <tr class="border-black">--}}
{{--                                <td class=" px-2 py-0.5 text-left">Total Income:</td>--}}
{{--                                <td class=" px-2 py-0.5 text-right">{{ number_format($income,2) }}</td>--}}
{{--                            </tr>--}}
{{--                            <tr class="border-black">--}}
{{--                                <td class=" px-2 py-0.5 text-left">Total Expenses:</td>--}}
{{--                                <td class=" px-2 py-0.5 text-right">{{ number_format(abs($expense),2) }}</td>--}}
{{--                            </tr>--}}
{{--                            <tr class="border-black">--}}
{{--                                <td class=" px-2 py-0.5 text-left">Profit & Loss:</td>--}}
{{--                                <td class=" px-2 py-0.5 text-right">{{ number_format($income - abs($expense),2) }}</td>--}}
{{--                            </tr>--}}
{{--                        </table>--}}
{{--                    </div>--}}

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




        </script>

    @endpush
</x-app-layout>
