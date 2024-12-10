<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            {{ __('Reports') }}
        </h2>

        <div class="flex justify-center items-center float-right">
            <a href="{{ route('dashboard') }}" class="flex items-center px-4 py-2 hover:text-white text-black bg-white border rounded-lg focus:outline-none hover:mc-bg-blue transition-colors duration-200 transform ml-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                </svg>
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="grid grid-cols-12 mb-4 gap-6">
                <x-card
                        link="{{ route('reports.student_fees_schedules') }}"
                        number="Student"
                        title="Fees Searching..."
                        imageSrc="{{ url('icons-images/student-fee-search.png') }}"
                        imageAlt="Users"
                />


                <x-card
                    link="{{ route('reports.mcsit_ledger_account') }}"
                    number="MCSIT"
                    title="LEDGER ACCOUNT"
                    imageSrc="{{ url('icons-images/student-fee-search.png') }}"
                    imageAlt="Users"
                />

                <x-card
                    link="{{ route('reports.student_summary_all_teacher') }}"
                    number="Students"
                    title="Summary All Teachers"
                    imageSrc="{{ url('icons-images/student-fee-search.png') }}"
                    imageAlt="Users"
                />

                <x-card
                        link="{{ route('reports.teacher_wise_student_timing') }}"
                        number="Teacher"
                        title="Wise Student Timing"
                        imageSrc="{{ url('icons-images/student-fee-search.png') }}"
                        imageAlt="Users"
                />



{{--                <x-card--}}
{{--                        link="{{ route('reports.new_admissions_date_wise') }}"--}}
{{--                        number="New"--}}
{{--                        title="Admission Date Wise"--}}
{{--                        imageSrc="{{ url('icons-images/student-fee-search.png') }}"--}}
{{--                        imageAlt="Users"--}}
{{--                />--}}

            </div>

        </div>
    </div>
</x-app-layout>
