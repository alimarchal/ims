<x-app-layout>
    <x-slot name="header">
{{--        <h2 class="font-semibold text-xl text-gray-800 leading-tight">--}}
{{--            {{ __('Dashboard') }}--}}
{{--        </h2>--}}

        <h2 class="animate-charcter font-bold font-semibold text-xl text-gray-800 leading-tight text-center">
            MOON CREATION SCHOOL OF INFORMATION TECHNOLOGY - IMS
        </h2>

        @push('header')
            <style>
                .animate-charcter {
                    background-image: linear-gradient(
                        -225deg,
                        #231557 0%,
                        #44107a 29%,
                        #ff1361 67%,
                        #fff800 100%
                    );
                    background-size: auto auto;
                    background-clip: border-box;
                    background-size: 200% auto;
                    color: #fff;
                    background-clip: text;
                    text-fill-color: transparent;
                    -webkit-background-clip: text;
                    -webkit-text-fill-color: transparent;
                    animation: textclip 2s linear infinite;
                }

                @keyframes textclip {
                    to {
                        background-position: 200% center;
                    }
                }
            </style>
        @endpush
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="grid grid-cols-12 gap-6">
                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 2]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y mc-bg-blue text-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[2] }}
                                </div>

                                <div class="mt-1 text-base font-bold">
                                    Total Active Students
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/students-dashboard.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 1]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[1] }}
                                </div>

                                <div class="mt-1 text-base font-bold">
                                    Enrolled Students
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/enrolled.png') }}" alt="Enrolled Students" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="javascript:;" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_income }}
                                </div>

                                <div class="mt-1 text-base font-bold">
                                    Today's Income
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/income.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="javascript:;" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_forecast_income }}
                                </div>

                                <div class="mt-1 text-base font-bold">
                                    Revenue Forecast
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/forecast.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('students.index',['filter[starts_between]' => \Carbon\Carbon::now()->format('m/d/Y') . ' – ' . \Carbon\Carbon::now()->format('m/d/Y')]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_new_admission }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    New Admissions
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/admissions.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('noteRegister.index',['filter[status]' => 'Open']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_open_notes }}
                                </div>

                                <div class="mt-1 text-base font-bold text-gray-600">
                                   New Notes
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/notes.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('noteRegister.index',['filter[status]' => 'Pending']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_pending_notes }}
                                </div>

                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Pending Notes
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/pending_notes.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('noteRegister.index',['filter[status]' => 'Closed']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_closed_notes }}
                                </div>

                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Closed Notes
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/closed_notes.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>

            </div>

            <h1 class="p-4 mc-bg-blue uppercase text-white font-extrabold text-center text-2xl shadow-xl rounded-lg my-4">Audit Observations Priority Wise</h1>

            <div class="grid grid-cols-12 gap-6">

                <a href="{{ route('auditObservation.index',['filter[priority]' => 'HIGH']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_high }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    High Priority
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/audit.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('auditObservation.index',['filter[priority]' => 'MEDIUM']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_medium }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Medium Priority
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/audit.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>
                <a href="{{ route('auditObservation.index',['filter[priority]' => 'LOW']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white">
                    <div class="p-5">
                        <div class="grid grid-cols-3 gap-1">
                            <div class="col-span-2">
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_low }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Low Priority
                                </div>
                            </div>
                            <div class="col-span-1 flex items-center justify-end">
                                <img src="{{ url('icons-images/audit.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                            </div>
                        </div>
                    </div>
                </a>


{{--                <a href="javascript:;" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white">--}}
{{--                    <div class="p-5">--}}
{{--                        <div class="grid grid-cols-3 gap-1">--}}
{{--                            <div class="col-span-2">--}}
{{--                                <div class="text-3xl font-bold leading-8">--}}
{{--                                    {{ 0 }}--}}
{{--                                </div>--}}
{{--                                <div class="mt-1 text-base font-bold text-gray-600">--}}
{{--                                    Medium Priority--}}
{{--                                </div>--}}
{{--                            </div>--}}
{{--                            <div class="col-span-1 flex items-center justify-end">--}}
{{--                                <img src="{{ url('icons-images/pending-audit.png') }}" alt="Students Dashboard" class="h-16 w-16" />--}}
{{--                            </div>--}}
{{--                        </div>--}}
{{--                    </div>--}}
{{--                </a>--}}
{{--                <a href="#" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white">--}}
{{--                    <div class="p-5">--}}
{{--                        <div class="grid grid-cols-3 gap-1">--}}
{{--                            <div class="col-span-2">--}}
{{--                                <div class="text-3xl font-bold leading-8">--}}
{{--                                    {{ 0 }}--}}
{{--                                </div>--}}
{{--                                <div class="mt-1 text-base font-bold text-gray-600">--}}
{{--                                    Low Priority--}}
{{--                                </div>--}}
{{--                            </div>--}}
{{--                            <div class="col-span-1 flex items-center justify-end">--}}
{{--                                <img src="{{ url('icons-images/discount.png') }}" alt="Students Dashboard" class="h-16 w-16" />--}}
{{--                            </div>--}}
{{--                        </div>--}}
{{--                    </div>--}}
{{--                </a>--}}
{{--                <a href="#" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white">--}}
{{--                    <div class="p-5">--}}
{{--                        <div class="grid grid-cols-3 gap-1">--}}
{{--                            <div class="col-span-2">--}}
{{--                                <div class="text-3xl font-bold leading-8">--}}
{{--                                    {{ 0 }}--}}
{{--                                </div>--}}
{{--                                <div class="mt-1 text-base font-bold text-gray-600">--}}
{{--                                    Branches Monthly Income--}}
{{--                                </div>--}}
{{--                            </div>--}}
{{--                            <div class="col-span-1 flex items-center justify-end">--}}
{{--                                <img src="{{ url('icons-images/cash.png') }}" alt="Students Dashboard" class="h-16 w-16" />--}}
{{--                            </div>--}}
{{--                        </div>--}}
{{--                    </div>--}}
{{--                </a>--}}
            </div>

            <h1 class="p-4 mc-bg-blue uppercase text-white font-extrabold text-center text-2xl shadow-xl rounded-lg my-4">MOON CREATIONS Executive Dashboard Daily Statistics</h1>
            <div class="grid grid-cols-12 gap-6">
                <div class="col-span-6 md:col-span-6 lg:col-span-6">
                    <div class="bg-white rounded-lg shadow-lg p-4" id="chart_two"></div>
                </div>

                <div class="col-span-6 md:col-span-6 lg:col-span-6">
                    <div class="bg-white rounded-lg shadow-lg p-4" id="chart"></div>
                </div>

                <div class="col-span-6 md:col-span-6 lg:col-span-6">
                    <div class="bg-white rounded-lg shadow-lg p-4" id="age_wise_chart"></div>
                </div>

                <div class="col-span-6 md:col-span-6 lg:col-span-6">
                    <div class="bg-white rounded-lg shadow-lg p-4" id="chart_subjects"></div>
                </div>

                <div class="col-span-12 md:col-span-12 lg:col-span-12">
                    <div class="bg-white rounded-lg shadow-lg p-4" id="chart_test_report"></div>
                </div>
            </div>
        </div>
    </div>

    @push('modals')
        <script>


            var options_two = {
                series: [
                    {{--                @foreach ($gender_wise as $gender => $count)--}}
                        {{--                    {{ $count }},--}}
                        {{--                @endforeach--}}
                        46,52, 2
                ],
                chart: {
                    width: '100%',
                    height: '400px',
                    type: 'pie',
                },
                legend: {
                    position: 'right',
                },
                title: {
                    text: 'Gender-Wise Students All Branches',
                    align: 'center',
                    margin: 0,
                    offsetX: 0,
                    offsetY: 0,
                    floating: false,
                    style: {
                        fontSize:  '14px',
                        fontWeight:  'bold',
                        fontFamily:  '', //undefined
                        color:  '#263238'
                    },
                },
                labels: [
                    {{--                @foreach ($gender_wise as $gender => $count)--}}
                        {{--                    '{{ $gender }} ({{ $count }})',--}}
                        {{--                @endforeach--}}
                        'Male', 'Female', 'Others'
                ],
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: 200
                        },
                        legend: {
                            position: 'right'
                        }
                    }
                }]
            };

            var chart_two = new ApexCharts(document.querySelector("#chart_two"), options_two);
            chart_two.render();


            var options = {
                series: [
                    {{--                @foreach ($opd_department_wise as $name => $count)--}}
                        {{--                    {{ $count }},--}}
                        {{--                @endforeach--}}
                        10,20,30,
                ],
                chart: {
                    width: '100%',
                    height: '400px',
                    type: 'pie',
                },
                legend: {
                    position: 'right',
                },
                title: {
                    text: 'Certificate Wise Active Students All Branches',
                    align: 'center',
                    margin: 0,
                    offsetX: 0,
                    offsetY: 0,
                    floating: false,
                    style: {
                        fontSize:  '14px',
                        fontWeight:  'bold',
                        fontFamily:  '', //undefined
                        color:  '#263238'
                    },
                },
                labels: [
                    {{--                @foreach ($opd_department_wise as $name => $count)--}}
                        {{--                    '{{ $name }}',--}}
                        {{--                @endforeach--}}
                        '3 Months',
                        '6 Months',
                        '1 Year',
                ],
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: 200
                        },
                        legend: {
                            position: 'right'
                        }
                    }
                }]
            };
            var chart = new ApexCharts(document.querySelector("#chart"), options);
            chart.render();


            var service_length_options = {
                series: [
                    {{--                @php $age_count = 0; @endphp--}}
                        {{--                    @foreach ($age_group_wise_data as $data => $count)--}}
                        {{--                    {{ $count }}, @php $age_count = $age_count + $count; @endphp--}}
                        {{--                @endforeach--}}
                        10,20,30,40,50
                ],
                dataLabels: {
                    formatter: function (val, opts) {
                        return opts.w.config.series[opts.seriesIndex]
                    },
                },
                chart: {
                    type: 'donut',
                    width: '100%',
                    height: '300px',
                    toolbar: {
                        show: true,
                        offsetX: 0,
                        offsetY: 0,
                        tools: {
                            download: true,
                            selection: true,
                            zoom: true,
                            zoomin: true,
                            zoomout: true,
                            pan: true,
                            reset: true | '<img src="/static/icons/reset.png" width="20">',
                            customIcons: []
                        },
                        export: {
                            csv: {
                                filename: undefined,
                                columnDelimiter: ',',
                                headerCategory: 'category',
                                headerValue: 'value',
                                dateFormatter(timestamp) {
                                    return new Date(timestamp).toDateString()
                                }
                            },
                            svg: {
                                filename: undefined,
                            },
                            png: {
                                filename: undefined,
                            }
                        },
                        autoSelected: 'zoom'
                    },
                },
                plotOptions: {
                    pie: {
                        startAngle: -90,
                        endAngle: 90,
                        offsetY: 10
                    }
                },
                // theme: {
                //     monochrome: {
                //         enabled: true,
                //         color: '#059f0f',
                //         shadeTo: 'dark',
                //         shadeIntensity: 0.65
                //     }
                // },
                // markers: {
                //     colors: ['#F44336', '#E91E63', '#9C27B0']
                // },
                labels: [
                    {{--                @foreach ($age_group_wise_data as $data => $count)--}}
                        {{--                    '{{ $data }}',--}}
                        {{--                @endforeach--}}
                        '15 to 20 Years','20 to 25 Years','25 to 30 Years','30 to 35 Years','35Years+',
                ],
                title: {
                    text: 'Total Student Age Wise',
                    align: 'center',
                    margin: 0,
                    offsetX: 0,
                    offsetY: 0,
                    floating: false,
                    style: {
                        fontSize:  '18px',
                        fontWeight:  'bold',
                        fontFamily:  undefined,
                        color:  '#263238'
                    },
                },
                grid: {
                    padding: {
                        bottom: -70
                    }
                },
                legend: {
                    position: 'bottom',
                },
                responsive: [{
                    breakpoint: 678,
                    options: {
                        chart: {
                            width: '200',
                            height:'480px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };
            var age_wise_chart = new ApexCharts(document.querySelector("#age_wise_chart"), service_length_options);
            age_wise_chart.render();

            var options_subjects = {
                series: [{
                    name: 'Admissions',
                    data: [
                        {{--                    @foreach ($admission_weekly_report as $date => $count)--}}
                            {{--                        {{ $count }},--}}
                            {{--                    @endforeach--}}
                            20,30,40,50, 60,
                    ]
                }],
                chart: {
                    type: 'bar',
                    width: '100%',
                    height: '280px',
                },

                title: {
                    text: 'Admission Statistics (Last 13 Days Including Today)',
                    align: 'center',
                    margin: 0,
                    offsetX: 0,
                    offsetY: 0,
                    floating: false,
                    style: {
                        fontSize:  '16px',
                        fontWeight:  'bold',
                        fontFamily:  undefined,
                        color:  '#0a0243'
                    },
                },

                plotOptions: {
                    bar: {
                        horizontal: false,
                        columnWidth: '55%',
                        endingShape: 'rounded'
                    },
                },
                dataLabels: {
                    enabled: false
                },
                stroke: {
                    show: true,
                    width: 2,
                    colors: ['transparent']
                },
                xaxis: {
                    categories: [
                        {{--                    @foreach ($admission_weekly_report as $date => $count)--}}
                            {{--                        '{{ $date }}',--}}
                            {{--                    @endforeach--}}
                        '27-Apr-24',
                        '26-Apr-24',
                        '25-Apr-24',
                        '24-Apr-24',
                        '23-Apr-24',
                    ],
                },
                yaxis: {
                    title: {
                        text: 'Total (Count)'
                    }
                },
                fill: {
                    opacity: 1
                },
                tooltip: {
                    y: {
                        formatter: function (val) {
                            return "" + val + ""
                        }
                    }
                }
            };

            var chart_options_subjects = new ApexCharts(document.querySelector("#chart_subjects"), options_subjects);
            chart_options_subjects.render();



            var options_test_report = {
                series: [
                    {{--                @foreach ($patient_test_daily_report as $key => $count)--}}
                        {{--                    {{ $count }},--}}
                        {{--                @endforeach--}}
                        50,10,30,10
                ],
                chart: {
                    width: '100%',
                    height: '400px',
                    type: 'pie',
                },
                legend: {
                    position: 'bottom',
                },
                title: {
                    text: 'Total Category Wise Students',
                    align: 'center',
                    margin: 0,
                    offsetX: 0,
                    offsetY: 0,
                    floating: false,
                    style: {
                        fontSize:  '14px',
                        fontWeight:  'bold',
                        fontFamily:  '', //undefined
                        color:  '#0a0243'
                    },
                },
                labels: [
                    {{--                @foreach ($patient_test_daily_report as $key => $count)--}}
                        {{--                    '{{ App\Models\FeeCategory::find($key)->name }} ({{ $count }})',--}}
                        {{--                @endforeach--}}
                    'General',
                    'Orphan',
                    'Deserving',
                    'Widow',
                ],
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: 200
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };
            var chart_test_report = new ApexCharts(document.querySelector("#chart_test_report"), options_test_report);
            chart_test_report.render();



        </script>
    @endpush
</x-app-layout>

