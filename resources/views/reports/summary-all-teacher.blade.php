<x-app-layout>
    <x-slot name="header">

        @php
            $searchCriteria = [];
            if (request('branch_id')) {
                $branch = \App\Models\Branch::find(request('branch_id'));
                $searchCriteria[] = 'Branch: ' . ($branch ? $branch->branch_custom_code : 'N/A');
            }
//            if (request('start_date')) {
//                $searchCriteria[] = 'Start Date: ' . request('start_date');
//            }
//            if (request('end_date')) {
//                $searchCriteria[] = 'End Date: ' . request('end_date');
//            }
            if (request('statusTypes')) {
                $statuses = \App\Models\Status::whereIn('name', request('statusTypes'))->get()->pluck('name')->join(', ');
                $searchCriteria[] = 'Statuses: ' . $statuses;
            }
            if (request('teacherIds')) {
                $teachers = \App\Models\User::whereIn('id', request('teacherIds'))->get()->pluck('name')->join(', ');
                $searchCriteria[] = 'Teachers: ' . $teachers;
            }
            $headerTitle = count($searchCriteria) > 0 ? 'Search Criteria: ' . join(' | ', $searchCriteria) : 'Final Student Summary';
        @endphp
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block ">
            {{ $headerTitle }} {{ \Carbon\Carbon::parse($start_date)->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($end_date)->format('d-M-Y') }}
        </h2>
        <div class="flex justify-center items-center float-right">

            <button  id="toggle" class="text-center px-2 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 transform dark:text-black dark:border-gray-200 dark:hover:bg-white dark:bg-gray-700 ml-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"  class="h-5 w-5" >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                </svg>

            </button>

            <button onclick="window.print()" class="text-center px-2 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 transform dark:text-black dark:border-gray-200 dark:hover:bg-white dark:bg-gray-700 ml-2" title="Members List">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                </svg>
            </button>

        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4">
        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg" id="filters" style="display: none">
            <div class="p-6">
                <form method="GET" action="{{ route('reports.student_summary_all_teacher') }}">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <x-label for="branch_id" value="{{ __('Branch') }}" />
                            <select name="branch_id" id="branch_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select a branch</option>
                                @foreach (\App\Models\Branch::all() as $branch)
                                    <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                                        {{ $branch->branch_custom_code }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <x-label for="start_date" value="{{ __('Start Date') }}"/>
                            <input name="start_date" type="date" id="start_date" value="{{ old('start_date', request('start_date')) }}" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        </div>

                        <div>
                            <x-label for="end_date" value="{{ __('End Date') }}"/>
                            <input name="end_date" type="date" id="end_date" value="{{ old('end_date', request('end_date')) }}" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        </div>

                        <div>

                        </div>


                        <div>
                            <x-label for="statusTypes" value="{{ __('Status') }}" />
                            <select name="statusTypes[]" id="statusTypes" multiple class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select a status</option>
                                @foreach(\App\Models\Status::all() as $item)
                                    <option value="{{ $item->name }}" {{ in_array($item->name, request('statusTypes', [])) ? 'selected' : '' }}>
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>


                        <div>
                            <x-label for="teacherIds" value="{{ __('Teachers') }}" />
                            <select name="teacherIds[]" id="teacherIds" multiple class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select a teacher</option>
                                @foreach(\App\Models\User::all() as $item)
                                    <option value="{{ $item->id }}" {{ in_array((string) $item->id, request('teacherIds', [])) ? 'selected' : '' }}>
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>


                    </div>

                    <div class="mt-4">
                        <x-button class="mc-bg-blue text-white hover:bg-black">
                            {{ __('Apply Filters') }}
                        </x-button>

                    </div>
                </form>
            </div>
        </div>
    </div>


    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <x-status-message class="ml-4 mt-4"/>
                <x-validation-errors class="ml-4 mt-4"/>
                <div class="relative overflow-x-auto rounded-lg ">

                    <table class="min-w-max w-full table-auto text-sm">
                        <thead>
                        <tr class="text-white mc-bg-blue border-white">
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" rowspan="2">Sr.No</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" rowspan="2">Teacher Name</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" rowspan="2">New Students</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" colspan="4">Discounted Students</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" colspan="3">Category</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" colspan="2">Gender</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center" rowspan="2">Grand Total</th>
                        </tr>
                        <tr class="text-white mc-bg-blue border-white">
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">10%</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">20%</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">50%</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">FLAT</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">Crash Program</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">Fast Track</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">Regular</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">Boys</th>
                            <th class="text-white mc-bg-blue border-white border px-2 py-2 text-center">Girls</th>
                        </tr>
                        </thead>

                        @php
                            $srNo = 1;
                            $grandTotals = [
                                'new_students' => 0,
                                'discount_10' => 0,
                                'discount_20' => 0,
                                'discount_50' => 0,
                                'discount_special' => 0,
                                'crash_program' => 0,
                                'fast_track' => 0,
                                'regular' => 0,
                                'male' => 0,
                                'female' => 0,
                                'grand_total' => 0
                            ];
                        @endphp

                        <tbody>
                        @foreach($teachers as $teacherName => $teacherData)
                            @php
                                $newStudents = 0;
                                $grandTotal = $newStudents + array_sum($teacherData['Gender']);

                                $grandTotals['new_students'] += $newStudents;
                                $grandTotals['discount_10'] += $teacherData['Discounted']['10'] ?? 0;
                                $grandTotals['discount_20'] += $teacherData['Discounted']['20'] ?? 0;
                                $grandTotals['discount_50'] += $teacherData['Discounted']['50'] ?? 0;
                                $grandTotals['discount_special'] += $teacherData['Discounted']['SPECIAL'] ?? 0;
                                $grandTotals['crash_program'] += $teacherData['Category']['Crash Program'] ?? 0;
                                $grandTotals['fast_track'] += $teacherData['Category']['Fast Track'] ?? 0;
                                $grandTotals['regular'] += $teacherData['Category']['Regular'] ?? 0;
                                $grandTotals['male'] += $teacherData['Gender']['Male'] ?? 0;
                                $grandTotals['female'] += $teacherData['Gender']['Female'] ?? 0;
                                $grandTotals['grand_total'] += $grandTotal;
                            @endphp
                            <tr class="border-b border-gray-200 hover:bg-gray-100">
                                <td class="py-1 px-2 text-center">{{ $srNo++ }}</td>
                                <td class="py-1 px-2 text-center">{{ \App\Models\User::find($teacherName)->name }}</td>
                                <td class="py-1 px-2 text-center">{{ $newStudents }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Discounted']['10'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Discounted']['20'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Discounted']['50'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Discounted']['SPECIAL'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Category']['Crash Program'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Category']['Fast Track'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Category']['Regular'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Gender']['Male'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $teacherData['Gender']['Female'] ?? 0 }}</td>
                                <td class="py-1 px-2 text-center">{{ $grandTotal }}</td>
                            </tr>
                        @endforeach
                        </tbody>

                        <tfoot>
                        <tr class="border-t-2 border-gray-300 font-bold bg-gray-200">
                            <td colspan="2" class="py-2 px-2 text-right">Grand Total</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['new_students'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['discount_10'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['discount_20'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['discount_50'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['discount_special'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['crash_program'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['fast_track'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['regular'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['male'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['female'] }}</td>
                            <td class="py-2 px-2 text-center">{{ $grandTotals['grand_total'] }}</td>
                        </tr>
                        </tfoot>
                    </table>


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