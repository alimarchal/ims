<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            Audit Observations
        </h2>

        <div class="flex justify-center items-center float-right">
            <button id="toggle" class="inline-flex items-center ml-2 px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-black focus:bg-black active:bg-black focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 mr-2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                </svg>
                Search
            </button>
            <a href="{{ route('note-register.create') }}" class="inline-flex items-center ml-2 px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-black focus:bg-black active:bg-black focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span class="hidden md:inline-block">New Note</span>
            </a>
            <a href="{{ route('dashboard') }}" class="inline-flex items-center ml-2 px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-black focus:bg-black active:bg-black focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                </svg>
            </a>
        </div>
    </x-slot>
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4">
        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg" id="filters" style="display: none">
            <div class="p-6">
                <form method="GET" action="{{ route('note-register.index') }}">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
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
                            <select name="filter[user_id_assigned_to]" id="assignee" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select assignee</option>
                                @foreach(\App\Models\User::all() as $user)
                                    <option value="{{ $user->id }}" {{ request('filter.user_id_assigned_to') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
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
                <div class="relative overflow-x-auto rounded-lg ">
                    <table class="min-w-max w-full table-auto">
                        <thead>
                        <tr class="bg-gray-200 text-white mc-bg-blue uppercase text-sm">

                            <th class="py-2 px-2 text-center">Branch</th>
                            <th class="py-2 px-2 text-center">Title</th>
                            <th class="py-2 px-2 text-center">Description</th>
                            <th class="py-2 px-2 text-center">priority</th>
                            <th class="py-2 px-2 text-center">Assigned to</th>
                            <th class="py-2 px-2 text-center">due date</th>
                            <th class="py-2 px-2 text-center">status</th>
                            <th class="py-2 px-2 text-center">Actions</th>
                        </tr>
                        </thead>
                        <tbody class="text-black text-md leading-normal ">

                        @foreach ($noteRegister as $cat)
                            <tr class="border-b border-gray-200 hover:bg-gray-100">
                                <td class="py-1 px-2 text-center">
                                    {{ $cat->branch?->branch_custom_code }}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    {!! Str::limit($cat->title, 20) !!}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    {!! Str::limit($cat->description, 15) !!}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    {{ $cat->priority }}
                                </td>

                                <td class="py-1 px-2 text-left">
                                    {{ $cat->user->name }}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    {{ \Carbon\Carbon::parse($cat->due_date)->format('d-M-Y') }}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    {{ $cat->status }}
                                </td>


                                <td class="py-1 px-2 text-center">
                                    <div class="flex item-center justify-center">
                                        <!-- Edit Button -->
                                        <a href="{{ route('note-register.show',$cat) }}"
                                           class="inline-flex items-center px-4 py-2 bg-blue-800 dark:bg-blue-200 border border-transparent rounded-md font-semibold text-xs text-white dark:text-blue-800 uppercase tracking-widest hover:bg-blue-700 dark:hover:bg-white focus:bg-blue-700 dark:focus:bg-white active:bg-blue-900 dark:active:bg-blue-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-blue-800 transition ease-in-out duration-150">
{{--                                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">--}}
{{--                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.207V18.5H3.793l13.439-13.439z"></path>--}}
{{--                                            </svg>--}}
                                            View
                                        </a>

                                        <!-- Delete Button -->
                                        {{--                                    <form action="{{ route('course.destroy', $cat) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this role?');" class="ml-2">--}}
                                        {{--                                        @csrf--}}
                                        {{--                                        @method('DELETE')--}}
                                        {{--                                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-red-800 dark:bg-red-200 border border-transparent rounded-md font-semibold text-xs text-white dark:text-red-800 uppercase tracking-widest hover:bg-red-700 dark:hover:bg-white focus:bg-red-700 dark:focus:bg-white active:bg-red-900 dark:active:bg-red-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-red-800 transition ease-in-out duration-150">--}}
                                        {{--                                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>--}}
                                        {{--                                            Delete--}}
                                        {{--                                        </button>--}}
                                        {{--                                    </form>--}}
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

            function showFilters() {
                targetDiv.style.display = 'block';
                targetDiv.style.opacity = '0';
                targetDiv.style.transform = 'translateY(-20px)';
                setTimeout(() => {
                    targetDiv.style.opacity = '1';
                    targetDiv.style.transform = 'translateY(0)';
                }, 10);
            }

            function hideFilters() {
                targetDiv.style.opacity = '0';
                targetDiv.style.transform = 'translateY(-20px)';
                setTimeout(() => {
                    targetDiv.style.display = 'none';
                }, 300);
            }

            btn.onclick = function(event) {
                event.stopPropagation();
                if (targetDiv.style.display === "none") {
                    showFilters();
                } else {
                    hideFilters();
                }
            };

            // Hide filters when clicking outside
            document.addEventListener('click', function(event) {
                if (targetDiv.style.display === 'block' && !targetDiv.contains(event.target) && event.target !== btn) {
                    hideFilters();
                }
            });

            // Prevent clicks inside the filter from closing it
            targetDiv.addEventListener('click', function(event) {
                event.stopPropagation();
            });

            // Add CSS for smooth transitions
            const style = document.createElement('style');
            style.textContent = `
        #filters {
            transition: opacity 0.3s ease, transform 0.3s ease;
        }
    `;
            document.head.appendChild(style);
        </script>
    @endpush
</x-app-layout>
