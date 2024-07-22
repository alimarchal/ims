<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            Audit Observations
        </h2>

        <div class="flex justify-center items-center float-right">
            <button id="toggle" class="inline-flex items-center ml-2 px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-black focus:bg-purple-700 active:bg-purple-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 mr-2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                </svg>
                Filter
            </button>
            <a href="{{ route('audit-observation.create') }}" class="inline-flex items-center ml-2 px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-black focus:bg-purple-700 active:bg-purple-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                New Audit Note
            </a>
            <a href="{{ route('dashboard') }}" class="inline-flex items-center ml-2 px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-black focus:bg-purple-700 active:bg-purple-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 mr-2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                </svg>
                Dashboard
            </a>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4">
        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg" id="filters" style="display: none">
            <div class="p-6">
                <form method="GET" action="{{ route('note-register.index') }}">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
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
                            <x-label for="priority" value="{{ __('Priority') }}" />
                            <select name="filter[priority]" id="priority" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select a priority</option>
                                <option value="HIGH" {{ request('filter.priority') == 'HIGH' ? 'selected' : '' }}>HIGH</option>
                                <option value="MEDIUM" {{ request('filter.priority') == 'MEDIUM' ? 'selected' : '' }}>MEDIUM</option>
                                <option value="LOW" {{ request('filter.priority') == 'LOW' ? 'selected' : '' }}>LOW</option>
                            </select>
                        </div>

                        <div>
                            <x-label for="status" value="{{ __('Status') }}"/>
                            <select name="filter[status]" id="status" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select a status</option>
                                <option value="OPEN" {{ request('filter.status') == 'OPEN' ? 'selected' : '' }}>OPEN</option>
                                <option value="PENDING" {{ request('filter.status') == 'PENDING' ? 'selected' : '' }}>PENDING</option>
                                <option value="CLOSED" {{ request('filter.status') == 'CLOSED' ? 'selected' : '' }}>CLOSED</option>
                            </select>
                        </div>

                        <div>
                            <x-label for="assignee" value="{{ __('Assignee') }}"/>
                            <select name="filter[assigned_to]" id="assignee" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select assignee</option>
                                @foreach(\App\Models\User::all() as $user)
                                    <option value="{{ $user->id }}" {{ request('filter.assigned_to') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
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
                <x-status-message class="mb-4"/>
                <div class="relative overflow-x-auto rounded-lg">
                    <table class="min-w-max w-full table-auto">
                        <thead>
                        <tr class="mc-bg-blue text-white uppercase text-sm">
                            <th class="py-2 px-2 text-center">Branch</th>
                            <th class="py-2 px-2 text-center">Title</th>
                            <th class="py-2 px-2 text-center">Assigned to</th>
                            <th class="py-2 px-2 text-center">Type</th>
                            <th class="py-2 px-2 text-center">Priority</th>
                            <th class="py-2 px-2 text-center">Status</th>
                            <th class="py-2 px-2 text-center">Due Date</th>
                            <th class="py-2 px-2 text-center">Actions</th>
                        </tr>
                        </thead>
                        <tbody class="text-black text-md leading-normal">
                        @foreach ($auditObservation as $observation)
                            <tr class="border-b border-gray-200 hover:bg-gray-100">
                                <td class="py-1 px-2 text-center">{{ $observation->branch?->branch_custom_code }}</td>
                                <td class="py-1 px-2 text-center">{!! Str::limit($observation->title, 20) !!}</td>
                                <td class="py-1 px-2 text-center">{{ $observation->assignedTo?->name }}</td>
                                <td class="py-1 px-2 text-center">{{ $observation->type }}</td>
                                <td class="py-1 px-2 text-center">{{ $observation->priority }}</td>
                                <td class="py-1 px-2 text-center">{{ $observation->status }}</td>
                                <td class="py-1 px-2 text-center">{{ \Carbon\Carbon::parse($observation->due_date)->format('d-M-Y') }}</td>
                                <td class="py-1 px-2 text-center">
                                    <div class="flex item-center justify-center">
                                        <a href="{{ route('audit-observation.show', $observation) }}" class="inline-flex items-center px-4 py-2 bg-blue-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 focus:bg-blue-700 active:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                            View
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @push('modals')
        <script>
            const targetDiv = document.getElementById("filters");
            const btn = document.getElementById("toggle");
            btn.onclick = function () {
                targetDiv.style.display = targetDiv.style.display === "none" ? "block" : "none";
            };
        </script>
    @endpush
</x-app-layout>