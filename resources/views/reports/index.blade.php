<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Settings') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="grid grid-cols-12 mb-4 gap-6">
                <x-card
                        link="{{ route('reports.student_fees_schedules') }}"
                        number="Student"
                        title="Fees"
                        imageSrc="{{ url('icons-images/student-fee-search.png') }}"
                        imageAlt="Users"
                />

            </div>

        </div>
    </div>
</x-app-layout>
