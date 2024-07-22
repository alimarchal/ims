<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            {{ __('Edit User') }}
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
                    <x-validation-errors class="mb-4" />
                    <x-status-message class="mb-4" />
                    <form method="POST" action="{{ route('users.update', $user->id) }}">
                        @csrf
                        @method('PUT')

                        <div>
                            <x-label for="name" value="{{ __('Name') }}" />
                            <x-input id="name" class="block mt-1 w-full" type="text" name="name" :value="$user->name" required autofocus autocomplete="name"/>
                        </div>

                        <div class="mt-4">
                            <x-label for="username" value="{{ __('Username') }}" />
                            <x-input id="username" class="block mt-1 w-full" type="text" name="username" :value="$user->username" required autofocus />
                        </div>

                        <div class="mt-4">
                            <x-label for="email" value="{{ __('Email') }}" />
                            <x-input id="email" class="block mt-1 w-full" type="email" name="email" :value="$user->email" required autocomplete="username" />
                        </div>


                        <div class="mt-2">
                            <x-label for="designation" value="{{ __('Designation') }}"/>
                            <x-input id="designation" class="block mt-1 w-full" type="text" name="designation" :value="$user->designation" required autofocus autocomplete="designation"/>
                        </div>

                        <div class="mt-2">
                            <x-label for="qualification" value="{{ __('Education Qualification') }}" :required="true"/>
                            <select name="qualification" id="qualification" required
                                    class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                <option value="">Select a qualification</option>
                                <option value="Secondary School Certificate / Matriculation / O - level"
                                        @if(old('qualification', $user->qualification) == 'Secondary School Certificate / Matriculation / O - level') selected @endif>
                                    Secondary School Certificate / Matriculation / O - level
                                </option>
                                <option value="Higher Secondary School Certificate / Intermediate/ A - level"
                                        @if(old('qualification', $user->qualification) == "Higher Secondary School Certificate / Intermediate/ A - level") selected @endif>
                                    Higher Secondary School Certificate / Intermediate/ A - level
                                </option>
                                <option value="Bachelor (14 Years) Degree"
                                        @if(old('qualification', $user->qualification) == "Bachelor (14 Years) Degree") selected @endif>
                                    Bachelor (14 Years) Degree
                                </option>
                                <option value="Bachelor (16 Years) Degree"
                                        @if(old('qualification', $user->qualification) == "Bachelor (16 Years) Degree") selected @endif>
                                    Bachelor (16 Years) Degree
                                </option>
                                <option value="Master (16 Years) Degree"
                                        @if(old('qualification', $user->qualification) == "Master (16 Years) Degree") selected @endif>
                                    Master (16 Years) Degree
                                </option>
                                <option value="Master/ MS (18 Years) Degree"
                                        @if(old('qualification', $user->qualification) == "Master/ MS (18 Years) Degree") selected @endif>
                                    Master/ MS (18 Years) Degree
                                </option>
                                <option value="M-Phil (18 Years) Degree"
                                        @if(old('qualification', $user->qualification) == "M-Phil (18 Years) Degree") selected @endif>
                                    M-Phil (18 Years) Degree
                                </option>
                                <option value="Doctorate Degree"
                                        @if(old('qualification', $user->qualification) == "Doctorate Degree") selected @endif>
                                    Doctorate Degree
                                </option>
                                <option value="MS leading to PhD"
                                        @if(old('qualification', $user->qualification) == "MS leading to PhD") selected @endif>
                                    MS leading to PhD
                                </option>
                                <option value="Post Doctorate"
                                        @if(old('qualification', $user->qualification) == "Post Doctorate") selected @endif>
                                    Post Doctorate
                                </option>
                                <option value="PGD"
                                        @if(old('qualification', $user->qualification) == "PGD") selected @endif>
                                    PGD
                                </option>
                            </select>

                        </div>


                        <div class="mt-2">
                            <x-label for="mobile_no" value="{{ __('Mobile No') }}" :required="true"/>
                            <x-input id="mobile_no" class="block mt-1 w-full" type="text" name="mobile_no" :value="$user->mobile_no" required/>
                        </div>

                        <div class="mt-2">
                            <x-label for="emergency_mobile_no" value="{{ __('Emergency Mobile No') }}" :required="true"/>
                            <x-input id="emergency_mobile_no" class="block mt-1 w-full" type="text" name="emergency_mobile_no" :value="$user->emergency_mobile_no" required/>
                        </div>


                        <div class="mt-2">
                            <x-label for="joining_date" value="{{ __('Joining Date') }}" :required="true"/>
                            <x-input id="joining_date" class="block mt-1 w-full" type="date" name="joining_date" :value="$user->joining_date" required/>
                        </div>

                        <div class="mt-4">
                            <x-label for="status" value="{{ __('Status') }}"/>
                            <select name="status" id="status" class="block mt-1 w-full border-gray-300 dark:border-gray-700 rounded-md shadow-sm">
                                <option value="">Select a status</option>
                                <option value="active" {{ old('status') == "active" ? 'selected' : '' }} @if($user->status == "active") selected @endif>active</option>
                                <option value="inactive" {{ old('status') == "inactive" ? 'selected' : '' }} @if($user->status == "inactive") selected @endif>inactive</option>
                            </select>
                        </div>


                        <div class="mt-4">
                            <label for="permissions" class="block text-gray-700 text-sm font-bold mb-2">Permissions:</label>
                            @foreach(\Spatie\Permission\Models\Permission::all() as $permission)
                                <div class="flex items-center">
                                    <input type="checkbox" name="permissions[]" id="permission_{{ $permission->id }}" value="{{ $permission->id }}" class="form-checkbox"
                                        {{ $user->hasPermissionTo($permission) ? 'checked' : '' }}>
                                    <label for="permission_{{ $permission->id }}" class="ml-2">{{ $permission->name }}</label>
                                </div>
                            @endforeach

                            @error('permissions')
                            <p class="text-red-500 text-xs italic mt-2">{{ $message }}</p>
                            @enderror
                        </div>



                        <div class="flex items-center justify-end mt-4">
                            <x-button class="ml-4">
                                {{ __('Update') }}
                            </x-button>
                        </div>
                    </form>



                </div>
            </div>
        </div>
    </div>
</x-app-layout>
