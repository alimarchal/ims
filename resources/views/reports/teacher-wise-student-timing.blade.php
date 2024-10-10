<x-app-layout>
    <x-slot name="header">
        @php
            $searchCriteria = [];
            if (request('branch_id')) {
                $branch = \App\Models\Branch::find(request('branch_id'));
                $searchCriteria[] = 'Branch: ' . ($branch ? $branch->branch_custom_code : 'N/A');
            }
            if (request('start_date')) {
                $searchCriteria[] = 'Start Date: ' . request('start_date');
            }
            if (request('end_date')) {
                $searchCriteria[] = 'End Date: ' . request('end_date');
            }
            if (request('statusTypes')) {
                $statuses = \App\Models\Status::whereIn('name', request('statusTypes'))->get()->pluck('name')->join(', ');
                $searchCriteria[] = 'Statuses: ' . $statuses;
            }
            if (request('teacherIds')) {
                $teachers = \App\Models\User::whereIn('id', request('teacherIds'))->get()->pluck('name')->join(', ');
                $searchCriteria[] = 'Teachers: ' . $teachers;
            }
            $headerTitle = count($searchCriteria) > 0 ? 'Search Criteria: ' . join(' | ', $searchCriteria) : 'Teacher Wise Students';
        @endphp
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            {{ $headerTitle }}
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

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4">
        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg" id="filters" style="display: none">
            <div class="p-6">
                <form method="GET" action="{{ route('reports.teacher_wise_student_timing') }}">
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
                                    <option value="{{ $item->id }}" {{ in_array($item->name, request('statusTypes', [])) ? 'selected' : '' }}>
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
{{--                        <table class="min-w-max w-full table-auto text-sm">--}}
{{--                            <thead>--}}
{{--                            <tr class="bg-gray-200 text-white mc-bg-blue uppercase text-sm print:text-black  ">--}}
{{--                                <th class="py-2 px-2 text-center print:border-1 print:border-black ">Sr.No</th>--}}
{{--                                <th class="py-2 px-2 text-center">Teacher Name</th>--}}
{{--                                @foreach($time_slot as $key)--}}
{{--                                    <th class="py-2 px-2 text-center ">{{ $key }}</th>--}}
{{--                                @endforeach--}}
{{--                                <th class="py-2 px-2 text-center ">Total</th>--}}
{{--                            </tr>--}}
{{--                            </thead>--}}
{{--                            @foreach ($results as $item)--}}
{{--                                <tbody class="text-black text-md leading-normal font-extrabold">--}}
{{--                                <tr class="border-b border-gray-200 hover:bg-gray-100">--}}

{{--                                    <td class="py-1 px-2 text-center">--}}
{{--                                        {{ $loop->iteration }}--}}
{{--                                    </td>--}}

{{--                                    <td class="py-1 px-2 text-center">--}}
{{--                                        {{ $item->teacher_name }}--}}
{{--                                    </td>--}}



{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'09:00-10:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'10:00-11:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'11:00-12:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'12:00-13:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'13:00-14:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'14:00-15:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'15:00-16:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'16:00-17:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'17:00-18:00'} }}</td>--}}
{{--                                    <td class="py-1 px-2 text-center">--}}
{{--                                        <a href="{{ route('students.index',[--}}
{{--                                                'filter[teacher_id]' => $item->{'teacher_id'},--}}
{{--                                                'filter[course_start_date]' => request('filter.course_start_date', $start_date->format('Y-m-d')),--}}
{{--                                                'filter[course_end_date]' => request('filter.course_start_date', $end_date->format('Y-m-d')),--}}
{{--                                            ]) }}"--}}
{{--                                           class="hover:underline text-blue-500">--}}
{{--                                            {{ $item->{'18:00-19:00'} }}--}}
{{--                                        </a>--}}
{{--                                    </td>--}}
{{--                                    <td class="py-1 px-2 text-center">{{ $item->{'19:00-20:00'} }}</td>--}}

{{--                                    <td class="py-1 px-2 text-center">--}}
{{--                                        {{ $item->Total }}--}}
{{--                                    </td>--}}

{{--                                </tr>--}}


{{--<tr class="border-b border-gray-200 hover:bg-gray-100">--}}
{{--    <td class="py-1 px-2 text-center">--}}
{{--        {{ $loop->iteration }}--}}
{{--    </td>--}}

{{--    <td class="py-1 px-2 text-center">--}}
{{--        {{ $item->teacher_name }}--}}
{{--    </td>--}}

{{--    @php--}}
{{--        $timeSlots = [--}}
{{--            '09:00-10:00', '10:00-11:00', '11:00-12:00', '12:00-13:00',--}}
{{--            '13:00-14:00', '14:00-15:00', '15:00-16:00', '16:00-17:00',--}}
{{--            '17:00-18:00', '18:00-19:00', '19:00-20:00'--}}
{{--        ];--}}
{{--    @endphp--}}

{{--    @foreach($timeSlots as $slot)--}}
{{--        <td class="py-1 px-2 text-center">--}}
{{--            @php--}}
{{--                $timeRange = explode('-', $slot);--}}
{{--                $startTime = $timeRange[0] . ':00';--}}
{{--                $endTime = $timeRange[1] . ':00';--}}
{{--            @endphp--}}
{{--            <a href="{{ route('students.index', [--}}
{{--                'filter[teacher_id]' => $item->teacher_id,--}}
{{--                'filter[course_start_time]' => $startTime,--}}
{{--                'filter[course_end_time]' => $endTime,--}}
{{--                'filter[course_start_date]' => request('filter.course_start_date', $start_date->format('Y-m-d')),--}}
{{--                'filter[course_end_date]' => request('filter.course_end_date', $end_date->format('Y-m-d')),--}}
{{--            ]) }}"--}}
{{--               class="hover:underline text-blue-500">--}}
{{--                {{ $item->{$slot} }}--}}
{{--            </a>--}}
{{--        </td>--}}
{{--    @endforeach--}}

{{--    <td class="py-1 px-2 text-center">--}}
{{--        {{ $item->Total }}--}}
{{--    </td>--}}
{{--</tr>--}}


{{--                                </tbody>--}}
{{--                            @endforeach--}}
{{--                        </table>--}}



                        <table class="min-w-max w-full table-auto text-sm">
                            <thead>
                            <tr class="bg-gray-200 text-white mc-bg-blue uppercase text-sm print:text-black">
                                <th class="py-2 px-2 text-center print:border-1 print:border-black">Sr.No</th>
                                <th class="py-2 px-2 text-center">Teacher Name</th>
                                @foreach($time_slot as $key)
                                    @php
                                        // Format time slot as '9-10am' or '5-6pm'
                                        list($slotStart, $slotEnd) = explode('-', $key);
                                        $startTimeFormatted = date('g', strtotime($slotStart));
                                        $endTimeFormatted = date('g', strtotime($slotEnd));
                                        $ampm = date('a', strtotime($slotEnd)); // 'am' or 'pm'
                                    @endphp
                                    <th class="py-2 px-2 text-center">{{ $startTimeFormatted . '-' . $endTimeFormatted . $ampm }}</th>
                                @endforeach
                                <th class="py-2 px-2 text-center">Total</th>
                            </tr>
                            </thead>
                            <tbody class="text-black text-md leading-normal font-extrabold">
                            @php
                                $srNo = 1;
                            @endphp
                            @foreach ($results as $teacherId => $item)
                                <tr class="border-b border-gray-200 hover:bg-gray-100">
                                    <!-- Serial Number -->
                                    <td class="py-1 px-2 text-center">
                                        {{ $srNo++ }}
                                    </td>
                                    <!-- Teacher Name -->
                                    <td class="py-1 px-2 text-center">
                                        {{ $teacherNames[$teacherId] ?? 'Unknown' }}
                                    </td>
                                    <!-- Time Slot Counts -->
                                    @foreach($time_slot as $slot)
                                        <td class="py-1 px-2 text-center">
                                            @php
                                                // Extract times for link parameters
                                                list($slotStart, $slotEnd) = explode('-', $slot);
                                                $startTime = date('H:i', strtotime($slotStart));
                                                $endTime = date('H:i', strtotime($slotEnd));
                                                // Get count for the slot
                                                $count = $item[$slot] ?? 0;
                                            @endphp
                                            <a href="{{ route('students.index', [
                            'filter[teacher_id]' => $teacherId,
                            'filter[course_start_time]' => $startTime,
                            'filter[course_end_time]' => $endTime,
                            'filter[course_start_date]' => request('filter.course_start_date', $start_date->format('Y-m-d')),
                            'filter[course_end_date]' => request('filter.course_end_date', $end_date->format('Y-m-d')),
                        ]) }}"
                                               class="hover:underline text-blue-500">
                                                {{ $count }}
                                            </a>
                                        </td>
                                    @endforeach
                                    <!-- Total Courses per Teacher -->
                                    <td class="py-1 px-2 text-center">
                                        {{ $item['teacher_total'] }}
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                            <!-- Grand Total Row -->
                            <tfoot>
                            <tr class="border-t-2 border-gray-300 font-bold bg-gray-200">
                                <td colspan="2" class="py-2 px-2 text-right">Grand Total</td>
                                @foreach($time_slot as $slot)
                                    <td class="py-2 px-2 text-center">
                                        {{ $grandTotal[$slot] ?? 0 }}
                                    </td>
                                @endforeach
                                <td class="py-2 px-2 text-center">
                                    {{ $grandTotal['total'] }}
                                </td>
                            </tr>
                            </tfoot>
                        </table>

                    </div>
{{--                @endif--}}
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
