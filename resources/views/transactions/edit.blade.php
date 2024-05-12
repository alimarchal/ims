<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            {{ __('Edit Account Category') }}
        </h2>

        <div class="flex justify-center items-center float-right">
            <a href="{{ route('accountCategory.index') }}"
               class="inline-flex items-center px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 focus:bg-blue-700 active:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                Back
            </a>
        </div>

    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-6 lg:p-8 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">

                    <form method="POST" action="{{ route('account.update', $account->id) }}">
                        <x-validation-errors class="mb-4 mt-4" />
                        <x-status-message class="mb-4" />
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mt-4">
                            <div class="mt-2">
                                <x-label for="account_name" value="{{ __('Name') }}" :required="true"/>
                                <x-input id="account_name" class="block mt-1 w-full" type="text" name="account_name" :value="$account->account_name" required autofocus autocomplete="name"/>
                            </div>


                            <div class="mt-2">
                                <x-label for="account_type" value="{{ __('Account Type') }}" :required="true"/>
                                <select name="account_type" id="account_type" required class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select account type...</option>
                                    @php
                                        $accountTypes = \App\Models\Account::select('account_type')->distinct()->pluck('account_type');
                                    @endphp
                                    @foreach($accountTypes as $type)
                                        <option value="{{ $type }}" @if($account->account_type == $type) selected @endif>
                                            {{ $type }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mt-2">
                                <x-label for="description" value="{{ __('Description') }}"/>
                                <x-input id="description" class="block mt-1 w-full" type="text" name="description" :value="$account->description" required autocomplete="description"/>
                            </div>



                        </div>


                        <div class="flex items-center justify-end mt-4">

                            <x-button class="ml-4">
                                {{ __('Update Account Category') }}
                            </x-button>
                        </div>
                    </form>


                </div>
            </div>
        </div>
    </div>
</x-app-layout>
