<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            {{ __('Create New User') }}
        </h2>

        <div class="flex justify-center items-center float-right">
            <a href="{{ route('users.index') }}"
               class="inline-flex items-center px-4 py-2 mc-bg-blue border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 focus:bg-blue-700 active:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                Back
            </a>
        </div>

    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-6 lg:p-8 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">
                    <!-- resources/views/users/create.blade.php -->
                    <x-validation-errors class="mb-4"/>
                    <form method="POST" action="{{ route('users.store') }}">
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mt-4">
                            <div class="mt-2">
                                <x-label for="name" value="{{ __('Name') }}"/>
                                <x-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name"/>
                            </div>

                            <div class="mt-2">
                                <x-label for="email" value="{{ __('Email') }}"/>
                                <x-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username"/>
                            </div>


                            <div class="mt-2">
                                <x-label for="username" value="{{ __('Username') }}"/>
                                <x-input id="username" class="block mt-1 w-full" type="text" name="username" :value="old('username')" required autofocus autocomplete="username"/>
                            </div>


                            <div class="mt-2">
                                <x-label for="designation" value="{{ __('Designation') }}"/>
                                <x-input id="designation" class="block mt-1 w-full" type="text" name="designation" :value="old('designation')" required autofocus autocomplete="designation"/>
                            </div>

                            <div class="mt-2">
                                <x-label for="qualification" value="{{ __('Education Qualification') }}" :required="true"/>
                                <select name="qualification" id="qualification" required
                                        class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a qualification</option>
                                    <option value="Secondary School Certificate / Matriculation / O - level" @if(old('qualification') == 'Secondary School Certificate / Matriculation / O - level') selected @endif>
                                        Secondary School Certificate / Matriculation /
                                        O - level
                                    </option>
                                    <option value="Higher Secondary School Certificate / Intermediate/ A - level" @if(old('qualification') == "Higher Secondary School Certificate / Intermediate/ A - level") selected @endif>Higher Secondary School Certificate /
                                        Intermediate/ A - level
                                    </option>
                                    <option value="Bachelor (14 Years) Degree" @if(old('qualification') == "Bachelor (14 Years) Degree") selected @endif>Bachelor (14 Years) Degree</option>
                                    <option value="Bachelor (16 Years) Degree" @if(old('qualification') == "Bachelor (16 Years) Degree") selected @endif>Bachelor (16 Years) Degree</option>
                                    <option value="Master (16 Years) Degree" @if(old('qualification') == "Master (16 Years) Degree") selected @endif>Master (16 Years) Degree</option>
                                    <option value="Master/ MS (18 Years) Degree" @if(old('qualification') == "Master/ MS (18 Years) Degree") selected @endif>Master/ MS (18 Years) Degree</option>
                                    <option value="M-Phil (18 Years) Degree" @if(old('qualification') == "M-Phil (18 Years) Degree") selected @endif>M-Phil (18 Years) Degree</option>
                                    <option value="Doctorate Degree" @if(old('qualification') == "Doctorate Degree") selected @endif>Doctorate Degree</option>
                                    <option value="MS leading to PhD" @if(old('qualification') == "MS leading to PhD") selected @endif>MS leading to PhD</option>
                                    <option value="Post Doctorate" @if(old('qualification') == "Post Doctorate") selected @endif>Post Doctorate</option>
                                    <option value="PGD" @if(old('qualification') == "PGD") selected @endif>PGD</option>
                                </select>
                            </div>


                            <div class="mt-2">
                                <x-label for="mobile_no" value="{{ __('Mobile No') }}" :required="true"/>
                                <x-input id="mobile_no" class="block mt-1 w-full" type="text" name="mobile_no" :value="old('mobile_no')" required/>
                            </div>

                            <div class="mt-2">
                                <x-label for="emergency_mobile_no" value="{{ __('Emergency Mobile No') }}" :required="true"/>
                                <x-input id="emergency_mobile_no" class="block mt-1 w-full" type="text" name="emergency_mobile_no" :value="old('emergency_mobile_no')" required/>
                            </div>


                            <div class="mt-2">
                                <x-label for="joining_date" value="{{ __('Joining Date') }}" :required="true"/>
                                <x-input id="joining_date" class="block mt-1 w-full" type="date" name="joining_date" :value="old('joining_date')" required/>
                            </div>


                            <div class="mt-2">
                                <x-label for="role" value="{{ __('Role') }}"/>
                                <select name="role" id="role" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                    <option value="">Select a role</option>
                                    @foreach ($roles as $id => $name)
                                        <option value="{{ $id }}" {{ old('role') == $id ? 'selected' : '' }}>{{ ucwords($name) }}</option>
                                    @endforeach
                                </select>
                            </div>


                            <div class="mt-2">
                                <x-label for="branch_id" value="{{ __('Branch') }}"/>
                                <select name="branch_id" id="branch_id" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                    <option value="">Select a branch</option>
                                    @foreach (\App\Models\Branch::where('status','active')->get() as $branch)
                                        <option value="{{ $branch->id }}" {{ old('branch_id') == $branch->id ? 'selected' : '' }}>{{ ucwords($branch->name) }}</option>
                                    @endforeach
                                </select>
                            </div>


                            <div class="mt-2">
                                <x-label for="password" value="{{ __('Password (Min 9 Character)') }}"/>
                                <x-input id="password" class="block mt-1 w-full" minlength="9" type="password" name="password" required autocomplete="new-password"/>
                            </div>

                            <div class="mt-2">
                                <x-label for="password_confirmation" value="{{ __('Confirm Password (Min 9 Character)') }}"/>
                                <x-input id="password_confirmation" class="block mt-1 w-full" minlength="9" type="password" name="password_confirmation" required autocomplete="new-password"/>
                            </div>


                            <div class="mt-2">
                                <x-label for="status" value="{{ __('Status') }}"/>
                                <select name="status" id="status"
                                        class="block mt-1 w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                                    <option value="" selected>None</option>
                                    <option value="active">active</option>
                                    <option value="inactive">inactive</option>
                                </select>
                            </div>

                        </div>


                        <div class="flex items-center justify-end mt-4">

                            <x-button class="ml-4">
                                {{ __('Create New User') }}
                            </x-button>
                        </div>
                    </form>


                </div>
            </div>
        </div>
    </div>
</x-app-layout>
