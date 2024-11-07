<x-app-layout>
    <x-slot name="header">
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
                                    <span style="font-size: 14px">
                                       As of ({{ date('d M, y') }})
                                    </span>
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Active Students
                                </div>
                            </div>
                            <img src="{{ url('icons-images/students-dashboard.png') }}" alt="Students Dashboard" class="h-16 w-16" />
                        </div>
                    </div>
                </a>

                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 9]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[9] }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Discontinue
                                </div>
                            </div>
                            <img src="{{ url('icons-images/enrolled.png') }}" alt="Enrolled Students" class="h-16 w-16" />
                        </div>
                    </div>
                </a>
                
                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 19]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[19] }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Freez Students
                                </div>
                            </div>
                            <img src="{{ url('icons-images/freez.png') }}" alt="Enrolled Students" class="h-16 w-16" />
                        </div>
                    </div>
                </a>


                <a href="{{ route('students.index',['filter[certificateIssued]='=> 'Yes']) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
{{--                                    {{ $status_count[14] }}--}}
                                    {{ \App\Models\IssuedCertificate::count() }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Certificate Issued
                                </div>
                            </div>
                            <img src="{{ url('icons-images/certified.png') }}" alt="Enrolled Students" class="h-16 w-16" />
                        </div>
                    </div>
                </a>


                <a href="{{ route('students.index',['filter[latestStatus.status_id]='=> 11]) }}" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ $status_count[11] }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Completed Course
                                </div>
                            </div>
                            <img src="{{ url('icons-images/coursework.png') }}" alt="Enrolled Students" class="h-16 w-16" />
                        </div>
                    </div>
                </a>
                


                <a href="javascript:;" class="transform hover:scale-105 transition duration-300 shadow-xl rounded-lg bg-white">
                    <div class="p-5">
                        <div class="flex justify-between items-center">
                            <div>
                                <div class="text-3xl font-bold leading-8">
                                    {{ number_format($this_month_forecast_income,2) }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    <span style="font-size: 14px">
                                        Forecasted ({{ date('M, Y') }})
                                    </span>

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
                                    {{ number_format($this_month_income,2) }}
                                </div>
                                <div class="mt-1 text-base font-bold">
                                    Income ({{ date('M, Y') }})
                                </div>
                            </div>
                            <img src="{{ url('icons-images/forecast.png') }}" alt="Revenue Forecast" class="h-16 w-16" />
                        </div>
                    </div>
                </a>
            </div>

            <h1 class="p-4 mc-bg-blue uppercase text-white font-extrabold text-center text-2xl shadow-xl rounded-lg my-4">MOON CREATIONS Executive Dashboard Daily Statistics</h1>

            <!-- Fourth section: Charts -->
            <div class="container mx-auto py-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 justify-items-center">
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart_two" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart_test_report" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="age_wise_chart" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart_subjects" class="mx-auto"></div>
                    </div>
                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="certificatePopularity" class="mx-auto"></div>
                    </div>

                    <div class="w-full max-w-2xl bg-white rounded-lg shadow-lg p-6">
                        <div id="chart" class="mx-auto"></div>
                    </div>
                </div>

{{--                <div class="mt-8">--}}
{{--                    <div class="w-full max-w-7xl mx-auto bg-white rounded-lg shadow-lg p-6">--}}
{{--                        <div id="chart" class="mx-auto"></div>--}}
{{--                    </div>--}}
{{--                </div>--}}
            </div>
        </div>
    </div>

    @push('modals')
        <script>
            var options_two = {
                series: [@foreach($gender_wise_count as $key => $value ) {{ $value }}, @endforeach],
                chart: {
                    width: '100%',
                    height: '400px',
                    type: 'pie',
                },
                legend: {
                    position: 'right',
                },
                title: {
                    text: 'Gender-Wise Students All Branches (Active Status)',
                    align: 'center',
                    style: {
                        fontSize: '14px',
                        fontWeight: 'bold',
                        color: '#263238'
                    },
                },
                labels: [@foreach($gender_wise_count as $key => $value ) '{{ $key }} ({{$value}})', @endforeach],
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: '100%',
                            height: '200px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };

            var chart_two = new ApexCharts(document.querySelector("#chart_two"), options_two);
            chart_two.render();

            var options = {
                series: [@foreach($districts as $key => $value)  {{ $value }}, @endforeach],
                chart: {
                    width: '100%',
                    height: '400px',
                    type: 'pie',
                },
                legend: {
                    position: 'right',
                },
                title: {
                    text: 'District Wise Active Students All Branches',
                    align: 'center',
                    style: {
                        fontSize: '14px',
                        fontWeight: 'bold',
                        color: '#263238'
                    },
                },
                labels: [@foreach($districts as $key => $value) '{{ $key }} ({{$value}})', @endforeach],
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: '100%',
                            height: '200px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };

            var chart = new ApexCharts(document.querySelector("#chart"), options);
            chart.render();

            var service_length_options = {
                series: [@foreach($orderedAgeDistribution as $key => $value ) {{ $value }}, @endforeach],
                chart: {
                    type: 'donut',
                    width: '100%',
                    height: '300px',
                },
                plotOptions: {
                    pie: {
                        startAngle: -90,
                        endAngle: 90,
                        offsetY: 10
                    }
                },
                labels: [@foreach($orderedAgeDistribution as $key => $value ) '{{ $key }} ({{ $value }})', @endforeach],
                title: {
                    text: 'Total Student Age Wise All Branches (Active)',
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
                            width: '100%',
                            height: '200px'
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
                    data: [@foreach($result_admission_statistics as $key => $value) {{ $value }}, @endforeach]
                }],
                chart: {
                    type: 'bar',
                    width: '100%',
                    height: '280px',
                },
                title: {
                    text: 'Admission Statistics (Last 2 Weeks Including Today)',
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
                    categories: [@foreach($result_admission_statistics as $key => $value) '{{ $key }}', @endforeach],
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
                },
                responsive: [{
                    breakpoint: 678,
                    options: {
                        chart: {
                            width: '100%',
                            height: '200px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };

            var chart_options_subjects = new ApexCharts(document.querySelector("#chart_subjects"), options_subjects);
            chart_options_subjects.render();

            var options_test_report = {
                series: [@foreach($categoryWiseStudents as $key => $value) {{ $value }}, @endforeach],
                chart: {
                    width: '100%',
                    height: '400px',
                    type: 'pie',
                },
                legend: {
                    position: 'right',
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
                labels: [@foreach($categoryWiseStudents as $key => $value) '{{ $key }} ({{$value}})', @endforeach],
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: '100%',
                            height: '200px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };

            var chart_test_report = new ApexCharts(document.querySelector("#chart_test_report"), options_test_report);
            chart_test_report.render();

            var options_certificatePopularity = {
                series: [@foreach($certificatePopularity as $item) {{ $item->count }}, @endforeach],
                labels: [@foreach($certificatePopularity as $item) '{{ $item->certificate_name }}', @endforeach],
                title: {
                    text: 'Certificate Popularity (All Branches)',
                    align: 'left',
                    style: {
                        fontSize: '14px',
                        fontWeight: 'bold',
                        color: '#263238'
                    },
                },
                chart: {
                    type: 'donut',
                    width: '100%',
                    height: '300px',
                },
                plotOptions: {
                    pie: {
                        startAngle: -90,
                        endAngle: 90,
                        offsetY: 10
                    }
                },
                grid: {
                    padding: {
                        bottom: -80
                    }
                },
                legend: {
                    position: 'bottom'
                },
                responsive: [{
                    breakpoint: 480,
                    options: {
                        chart: {
                            width: '100%',
                            height: '200px'
                        },
                        legend: {
                            position: 'bottom'
                        }
                    }
                }]
            };

            var chart_certificatePopularity = new ApexCharts(document.querySelector("#certificatePopularity"), options_certificatePopularity);
            chart_certificatePopularity.render();
        </script>
    @endpush
</x-app-layout>