<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            {{ __('Accounts') }}
        </h2>

        <div class="flex justify-center items-center float-right">

            <a href="{{ route('account.create') }}" class="flex items-center px-4 py-2 text-gray-600 bg-white border rounded-lg focus:outline-none hover:bg-gray-100 transition-colors duration-200 transform dark:text-gray-200 dark:border-gray-200  dark:hover:bg-gray-700 ml-2">
                <svg data-slot="icon" fill="none" class="h-6 w-6" stroke-width="1.5" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"></path>
                </svg>
            </a>


            <a href="{{ route('settings') }}" class="flex items-center px-4 py-2 hover:text-white text-black bg-white border rounded-lg focus:outline-none hover:mc-bg-blue transition-colors duration-200 transform ml-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                </svg>
            </a>

        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <x-validation-errors class="mb-4 mt-4" />
                <x-status-message class="mb-4" />
                @if($categories->isNotEmpty())
                    <div class="relative overflow-x-auto rounded-lg ">
                        <table class="min-w-max w-full table-auto">
                            <thead>
                            <tr class="bg-gray-200 text-white mc-bg-blue uppercase text-sm" >
                                <th class="py-2 px-2 text-center">ID</th>
                                <th class="py-2 px-2 text-left">Account Name</th>
                                <th class="py-2 px-2 text-left">Account Type</th>
                                <th class="py-2 px-2 text-left">Description</th>
                                <th class="py-2 px-2 text-left">opening balance</th>
                                <th class="py-2 px-2 text-left">current balance</th>
                            </tr>
                            </thead>
                            @foreach($categories as $category)
                                <tbody class="text-black text-md leading-normal ">
                                <tr class="border-b border-gray-200 hover:bg-gray-100">
                                    <td class="py-1 px-2 text-center">
                                        {{ $loop->iteration }}
                                    </td>
                                    <td class="py-1 px-2 text-left">
                                        <a href="{{ route('account.edit', $category->id) }}" class="hover:underline text-blue-600">
                                            {{ $category->account_name }}
                                        </a>
                                    </td>

                                    <td class="py-1 px-2 text-left">
                                        {{ $category->account_type }}
                                    </td>
                                    <td class="py-1 px-2 text-left">
                                        {{ $category->description }}
                                    </td>

                                    <td class="py-1 px-2 text-right">
                                        {{ number_format($category->opening_balance,2) }}
                                    </td>

                                    <td class="py-1 px-2 text-right">
                                        {{ number_format($category->current_balance,2) }}
                                    </td>
                                </tr>
                                </tbody>
                            @endforeach

                            <tfoot class="text-black text-md leading-normal ">
                                <tr class="border-b border-gray-200 hover:bg-gray-100">
                                <td class="py-1 px-2 text-right font-extrabold" colspan="4">
                                    Total:
                                </td>


                                <td class="py-1 px-2 text-right font-extrabold">
                                    {{ number_format($categories->sum('opening_balance'),2) }}
                                </td>

                                <td class="py-1 px-2 text-right font-extrabold">
                                    {{ number_format($categories->sum('current_balance'),2) }}
                                </td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

</x-app-layout>
