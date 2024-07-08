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
            <!-- First section: 4 cards per row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 2]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[2] }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Total Active Students
                                </div>
                            </div>
                            <img src="{{ url('icons-images/students-dashboard.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 1]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[1] }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Enrolled Students
                                </div>
                            </div>
                            <img src="{{ url('icons-images/enrolled.png') }}" alt="Enrolled Students" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="javascript:;" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_income }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Today's Income
                                </div>
                            </div>
                            <img src="{{ url('icons-images/income.png') }}" alt="Today's Income" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="javascript:;" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_forecast_income }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Revenue Forecast
                                </div>
                            </div>
                            <img src="{{ url('icons-images/forecast.png') }}" alt="Revenue Forecast" class="h-16 w-16" />
                        </div>
                    </div>
                </a>
            </div>

            <!-- Second section: 4 cards per row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <a href="{{ route('students.index',['filter[starts_between]' => \Carbon\Carbon::now()->format('m/d/Y') . ' – ' . \Carbon\Carbon::now()->format('m/d/Y')]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_new_admission }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    New Admissions
                                </div>
                            </div>
                            <img src="{{ url('icons-images/admissions.png') }}" alt="New Admissions" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="{{ route('noteRegister.index',['filter[status]' => 'Open']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_open_notes }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Open Notes
                                </div>
                            </div>
                            <img src="{{ url('icons-images/notes.png') }}" alt="New Notes" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="{{ route('noteRegister.index',['filter[status]' => 'Pending']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_pending_notes }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Pending Notes
                                </div>
                            </div>
                            <img src="{{ url('icons-images/pending_notes.png') }}" alt="Pending Notes" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="{{ route('noteRegister.index',['filter[status]' => 'Closed']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $today_closed_notes }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Closed Notes
                                </div>
                            </div>
                            <img src="{{ url('icons-images/closed_notes.png') }}" alt="Closed Notes" class="h-16 w-16" />
                        </div>
                    </div>
                </a>
            </div>

            <h1 class="p-4 mc-bg-blue uppercase text-white font-extrabold text-center text-2xl shadow-xl rounded-lg my-4">Audit Observations Priority Wise</h1>

            <!-- Third section: 4 cards per row -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <a href="{{ route('auditObservation.index',['filter[priority]' => 'HIGH', 'filter[status]' => 'Closed']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_high }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    High Priority
                                </div>
                            </div>
                            <svg class="h-16 w-16 text-red-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                    </div>
                </a>

                <a href="{{ route('auditObservation.index',['filter[priority]' => 'MEDIUM', 'filter[status]' => 'Closed']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_medium }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Medium Priority
                                </div>
                            </div>
                            <svg class="h-16 w-16 text-yellow-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                    </div>
                </a>

                <a href="{{ route('auditObservation.index',['filter[priority]' => 'LOW', 'filter[status]' => 'Closed' ]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_low }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Low Priority
                                </div>
                            </div>
                            <svg class="h-16 w-16 text-green-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                    </div>
                </a>

                <a href="{{ route('auditObservation.index',['filter[status]' => 'Closed']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $audit_observation_closed }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-600">
                                    Audit Closed
                                </div>
                            </div>
                            <svg class="h-16 w-16 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                        </div>
                    </div>
                </a>
            </div>

            <h1 class="p-4 mc-bg-blue uppercase text-white font-extrabold text-center text-2xl shadow-xl rounded-lg my-4">MOON CREATIONS Executive Dashboard Daily Statistics</h1>

            <!-- Fourth section: Charts -->
            <div class="container mx-auto  py-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 justify-items-center">
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart_two" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="age_wise_chart" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart_subjects" class="mx-auto"></div>
                    </div>
                </div>
                <div class="mt-8">
                    <div class="w-full max-w-4xl mx-auto bg-white rounded-lg shadow-lg p-6">
                        <div id="chart_test_report" class="mx-auto"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('modals')
        <script>
            // Configuration for Gender-Wise Students Chart
            var options_two = {
                series: [46, 52, 2],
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
                    style: {
                        fontSize: '14px',
                        fontWeight: 'bold',
                        color: '#263238'
                    },
                },
                labels: ['Male', 'Female', 'Others'],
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

            // Configuration for Certificate-Wise Active Students Chart
            var options = {
                series: [10, 20, 30],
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
                    style: {
                        fontSize: '14px',
                        fontWeight: 'bold',
                        color: '#263238'
                    },
                },
                labels: ['3 Months', '6 Months', '1 Year'],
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

            // Configuration for Age-Wise Students Chart
            var service_length_options = {
                series: [10, 20, 30, 40, 50],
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
                labels: ['15 to 20 Years', '20 to 25 Years', '25 to 30 Years', '30 to 35 Years', '35Years+'],
                title: {
                    text: 'Total Student Age Wise',
                    align: 'center',
                    style: {
                        fontSize: '18px',
                        fontWeight: 'bold',
                        color: '#263238'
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
                            height: '480px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };

            var age_wise_chart = new ApexCharts(document.querySelector("#age_wise_chart"), service_length_options);
            age_wise_chart.render();

            // Configuration for Admission Statistics Chart
            var options_subjects = {
                series: [{
                    name: 'Admissions',
                    data: [20, 30, 40, 50, 60]
                }],
                chart: {
                    type: 'bar',
                    width: '100%',
                    height: '280px',
                },
                title: {
                    text: 'Admission Statistics (Last 13 Days Including Today)',
                    align: 'center',
                    style: {
                        fontSize: '16px',
                        fontWeight: 'bold',
                        color: '#0a0243'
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
                    categories: ['27-Apr-24', '26-Apr-24', '25-Apr-24', '24-Apr-24', '23-Apr-24'],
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

            // Configuration for Category-Wise Students Chart
            var options_test_report = {
                series: [50, 10, 30, 10],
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
                    style: {
                        fontSize: '14px',
                        fontWeight: 'bold',
                        color: '#0a0243'
                    },
                },
                labels: ['General', 'Orphan', 'Deserving', 'Widow'],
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


            // Call on initial load and window resize
            window.addEventListener('load', updateChartSizes);
            window.addEventListener('resize', updateChartSizes);

            // Render charts
            chart_two.render();
            chart.render();
            age_wise_chart.render();
            chart_options_subjects.render();
            chart_test_report.render();
        </script>
    @endpush
</x-app-layout>

