<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            {{ __('Fee Schedule Reporting') }}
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
                <!-- Admission No -->
                <div>
                    <x-label for="student_id" value="{{ __('Student ID') }}"/>
                    <x-input id="student_id" class="block mt-1 w-full" type="text" name="filter[student_id]" value="{{ request('filter.student_id') }}"/>
                </div>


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

                <div>
                    <x-label for="institute_class_id" value="{{ __('Lab / Class') }}" class="pb-0.5" :required="false"/>
                    <select name="filter[institute_class_id]" id="institute_class_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select Lab/Class</option>
{{--                        @foreach (\App\Models\InstituteClass::where('status',1)->orderBy('name','DESC')->get() as $ic)--}}
{{--                            <option value="{{ $ic->id }}">{{ $ic->name }}</option>--}}
{{--                        @endforeach--}}
                    </select>
                </div>

                <div>
                    <x-label for="institute_class_time_id" value="{{ __('Class Time Starts') }}" class="pb-0.5" :required="false"/>
                    <select name="filter[institute_class_time_id]" id="institute_class_time_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select Class Time</option>
                    </select>
                </div>




                <div>
                    <x-label for="course_id" value="{{ __('Course') }}" />
                    <select name="filter[course_id]" id="course_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a course</option>
                        @foreach (\App\Models\Course::all() as $cr)
                            <option value="{{ $cr->id }}" {{ request('filter.course_id') == $cr->id ? 'selected' : '' }}>
                                {{ $cr->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-label for="gender" value="{{ __('Gender') }}"/>
                    <select name="filter[student.gender]" id="gender" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a gender</option>
                        <option value="Male" @if(!empty(request('filter')['student.gender'])) {{ request("filter")['student.gender'] == 'Male' ? 'selected' : '' }} @endif >Male</option>
                        <option value="Female" @if(!empty(request('filter')['student.gender'])) {{ request("filter")['student.gender'] == 'Female' ? 'selected' : '' }} @endif>Female</option>
                        <option value="Other" @if(!empty(request('filter')['student.gender'])) {{ request("filter")['student.gender'] == 'Other' ? 'selected' : '' }} @endif>Other</option>
                    </select>
                </div>


                <div>
                    <x-label for="status" value="{{ __('Status') }}"/>
                    <select name="filter[status]" id="status" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a fee status</option>
                        <option value="Paid"  {{ request('filter.status') == 'Paid' ? 'selected' : '' }}>Paid</option>
                        <option value="Un-Paid"  {{ request('filter.status') == 'Un-Paid' ? 'selected' : '' }}>Un-Paid</option>
                        <option value="Canceled"  {{ request('filter.status') == 'Canceled' ? 'selected' : '' }}>Canceled</option>
                    </select>
                </div>


                <div>
                    <x-label for="status_id" value="{{ __('Student Status') }}"/>
                    <select name="filter[student.latestStatus.status_id]" id="status_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                        <option value="">Select a student status</option>
                        @foreach (\App\Models\Status::all() as $st)
                            <option value="{{ $st->id }}" @if(!empty(request('filter')['student.latestStatus.status_id'])) {{ request("filter")['student.latestStatus.status_id'] == $st->id ? 'selected' : '' }} @endif >
                                {{ $st->name }}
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
    <div class="py-6">
        <div class="max-w-8xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden ">
                <div class="relative overflow-x-auto rounded-lg">


                    <x-status-message class="ml-4 mt-4"/>
                    <x-validation-errors class="ml-4 mt-4"/>

                    <table class="min-w-max w-full table-auto ">
                        <thead>
                        <tr class="mc-bg-blue text-white uppercase text-md">
                            <th class="py-2 px-2 text-center">ID</th>
                            <th class="py-2 px-2 text-center">BRCODE</th>
                            <th class="py-2 px-2 text-center"><abbr title="Student ID">SID</abbr></th>
                            <th class="py-2 px-2 text-left">Course</th>
                            <th class="py-2 px-2 text-center">Class</th>
                            <th class="py-2 px-2 text-center">CLS Time</th>
                            <th class="py-2 px-2 text-center">FEE DATE</th>
                            <th class="py-2 px-2 text-center">FEE DUE DATE</th>
                            <th class="py-2 px-2 text-center">Fee</th>
                            <th class="py-2 px-2 text-center">Late Fee</th>
                            <th class="py-2 px-2 text-center">Payment Date</th>
                            <th class="py-2 px-2 text-center">Paid Amount</th>
                            <th class="py-2 px-2 text-center">Status</th>
                        </tr>
                        </thead>
                        @foreach($fee_schedules as $fs)
                            <tbody class="text-black leading-normal ">
                                <tr class="border-b hover:bg-gray-100 text-sm ">
                                    <td class="py-1 px-2 text-center">
                                        {{ $loop->iteration }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $fs->branch->branch_custom_code }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        <a href="{{ route('admission.fee-schedule', $fs->student_id) }}" class="text-blue-700 hover:underline" target="_blank">{{ $fs->student_id }}</a>
                                    </td>

                                    <td class="py-1 px-2 text-left">
                                        {{ $fs->course->name }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $fs->institute_class->name }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ \Carbon\Carbon::parse($fs->institute_class_time->start_time)->format('h') . '-' . \Carbon\Carbon::parse($fs->institute_class_time->end_time)->format('ha') }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ \Carbon\Carbon::parse($fs->issue_date)->format('d-M-y') }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ \Carbon\Carbon::parse($fs->due_date)->format('d-M-y') }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $fs->fee_amount }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $fs->fee_amount_after_due_date }}
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        @if(!empty($fs->payment_date))
                                            {{ \Carbon\Carbon::parse($fs->payment_date)->format('d-m-y H:i:s') }}
                                        @else
                                        @endif
                                    </td>

                                    <td class="py-1 px-2 text-center">
                                        {{ $fs->payment_amount }}
                                    </td>

                                    <td class="py-1 px-2 text-center @if($fs->status == "Un-Paid") bg-red-500 font-bold text-white @else bg-green-600 font-bold text-white @endif">
                                        {{ $fs->status }}
                                    </td>
                                </tr>
                            </tbody>
                        @endforeach

                        <tfoot class="text-black leading-normal">
                            <tr class="border-b text-sm hover:bg-amber-500 font-bold">
                                <td class="py-1 px-2 text-right" colspan="8">
                                    Total:
                                </td>

                                <td class="py-1 px-2 text-center">
                                    {{ number_format($fee_schedules->sum('fee_amount'),2) }}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    {{ number_format($fee_schedules->sum('fee_amount_after_due_date'),2) }}
                                </td>

                                <td class="py-1 px-2 text-right"></td>
                                <td class="py-1 px-2 text-center">
                                    {{ number_format($fee_schedules->sum('payment_amount'),2) }}
                                </td>

                                <td class="py-1 px-2 text-right"></td>

                            </tr>
                        </tfoot>

                    </table>
                </div>
            </div>
        </div>
    </div>
    @push('modals')
        <script>
            {{--document.addEventListener('DOMContentLoaded', function () {--}}
            {{--    const classSelect = document.getElementById('institute_class_id');--}}
            {{--    const timeSelect = document.getElementById('institute_class_time_id');--}}

            {{--    // Generate the base URL with a placeholder for the class ID--}}
            {{--    const baseUrl = "{{ route('institute-class-time.get-class-time', ['instituteClassTime' => 'PLACEHOLDER']) }}";--}}

            {{--    classSelect.onchange = function() {--}}
            {{--        const classId = this.value;--}}

            {{--        // document.getElementById('hidden_institute_class_id').value = classId;--}}


            {{--        // Clear existing options except the first one--}}
            {{--        timeSelect.length = 1;--}}

            {{--        // Replace 'PLACEHOLDER' in the URL with the actual class ID--}}
            {{--        const fetchUrl = baseUrl.replace('PLACEHOLDER', classId);--}}

            {{--        // Fetch new class times if a class is selected--}}
            {{--        if (classId) {--}}
            {{--            fetch(fetchUrl)--}}
            {{--                .then(response => response.json())--}}
            {{--                .then(data => {--}}
            {{--                    // Populate class timing select--}}
            {{--                    data.forEach(function(item) {--}}
            {{--                        let option = new Option(item.formatted_time, item.id);--}}
            {{--                        timeSelect.add(option);--}}
            {{--                    });--}}
            {{--                })--}}
            {{--                .catch(error => console.error('Error fetching class times:', error));--}}
            {{--        }--}}
            {{--    };--}}
            {{--});--}}



            // $(document).ready(function() {
            //     $('#institute_class_id').change(function() {
            //         var instituteClassId = $(this).val();
            //
            //         $('#institute_class_time_id').empty().append('<option value="">Select Class Time</option>');
            //
            //         if (instituteClassId) {
            //             $.ajax({
            //                 url: '/institute-class-time/' + instituteClassId,
            //                 type: 'GET',
            //                 dataType: 'json',
            //                 success: function(data) {
            //                     $('#institute_class_time_id').empty().append('<option value="">Select Class Time</option>');
            //                     if (data && data.length > 0) {
            //                         $.each(data, function() {
            //                             var startHour = parseInt(this.start_time.substring(11, 13));
            //                             var startMinute = this.start_time.substring(14, 16);
            //                             var endHour = parseInt(this.end_time.substring(11, 13));
            //                             var endMinute = this.end_time.substring(14, 16);
            //
            //                             // Check if the end minute is "59" and adjust the end time accordingly
            //                             if (endMinute === "59") {
            //                                 endMinute = "00"; // Reset minutes to "00"
            //                                 endHour += 1; // Increment the hour by 1
            //                             }
            //
            //                             // Convert to 12-hour format and determine AM/PM
            //                             var startAmPm = startHour >= 12 ? 'PM' : 'AM';
            //                             var endAmPm = endHour >= 12 ? 'PM' : 'AM';
            //                             startHour = startHour % 12;
            //                             startHour = startHour ? startHour : 12; // Convert hour '0' to '12'
            //                             endHour = endHour % 12;
            //                             endHour = endHour ? endHour : 12; // Convert hour '0' to '12'
            //
            //                             var startTime = (startHour < 10 ? '0' : '') + startHour + ':' + startMinute + startAmPm.toLowerCase();
            //                             var endTime = (endHour < 10 ? '0' : '') + endHour + ':' + endMinute + endAmPm.toLowerCase();
            //
            //                             $('#institute_class_time_id').append('<option value="' + this.id + '">' + startTime + ' to ' + endTime + '</option>');
            //                         });
            //                     } else {
            //                         console.log("No class times available");
            //                     }
            //
            //                     $('#institute_class_time_id').select2();
            //                 },
            //
            //                 error: function() {
            //                     console.log('Error fetching class times');
            //                 }
            //             });
            //         }
            //     });
            // });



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
