<x-app-layout>
    @push('header')
        <script src="https://cdn.tiny.cloud/1/izbyerk8x92uls8z2ulnezm5uaudhf41lw0lebop5ba724o5/tinymce/6/tinymce.min.js" referrerpolicy="origin"></script>
        <script>
            tinymce.init({
                selector: "textarea",
                plugins: "anchor autolink charmap codesample emoticons image link lists media searchreplace table visualblocks wordcount",
                toolbar: "undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link image media table | align lineheight | numlist bullist indent outdent | emoticons charmap | removeformat",
            });
        </script>
    @endpush
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            New Audit Observation
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl sm:rounded-lg">
                <div class="p-4 lg:p-4 bg-white dark:bg-gray-800 dark:bg-gradient-to-bl dark:from-gray-700/50 dark:via-transparent border-b border-gray-200 dark:border-gray-700">
                    <form method="POST" action="{{ route('noteRegister.store') }}" enctype="multipart/form-data">
                        <x-validation-errors class="mb-4 mt-4" />
                        <x-status-message class="mb-4" />
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-1 lg:grid-cols-1 gap-4 mt-4" style="padding-left: 50px !important; padding-right: 50px !important;">
                            <div>
                                <x-label for="title" value="Audit Title" :required="true" />
                                <x-input id="title" name="title" class="block mt-1 w-full" type="text" />
                            </div>


                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mt-4"  style="padding-left: 50px !important; padding-right: 50px !important;">

                            <div>
                                <x-label for="branch_id" value="{{ __('Branch ') }}" class="mb-1" :required="true"/>
                                <select name="branch_id" id="branch_id" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a branch...</option>
                                    @foreach(\App\Models\Branch::all() as $branch)
                                        <option value="{{ $branch->id }}" {{ request('filter.branch_id') == $branch->id ? 'selected' : '' }}>{{ $branch->branch_custom_code }}</option>
                                    @endforeach
                                </select>
                            </div>


                            @php
                                $data = ['FINDING', 'RECOMMENDATION', 'COMMENT', 'FINANCIAL', 'OPERATIONAL', 'COMPLIANCE'];
                                $status = ['Pending', 'In Progress', 'Resolved', 'Closed', 'Open', 'Deferred', 'Disputed', 'Partially Resolved', 'Reopened', 'Not Applicable'];
                            @endphp
                            <div>
                                <x-label for="type" value="{{ __('Type') }}" class="mb-1" :required="true"/>
                                <select name="type" id="type" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a type</option>
                                    @foreach($data as $dt)
                                        <option value="{{ $dt }}" {{ request('filter.type') === $dt ? 'selected' : '' }}>{{ $dt }}</option>
                                    @endforeach
                                </select>
                            </div>


                            <div>
                                <x-label for="priority" value="{{ __('Priority') }}" class="mb-1" :required="true"/>
                                <select name="priority" id="priority" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a priority</option>
                                    <option value="HIGH" {{ request('filter.priority') === 'HIGH' ? 'selected' : '' }}>HIGH</option>
                                    <option value="MEDIUM" {{ request('filter.priority') === 'MEDIUM' ? 'selected' : '' }}>MEDIUM</option>
                                    <option value="LOW" {{ request('filter.priority') === 'LOW' ? 'selected' : '' }}>LOW</option>
                                </select>
                            </div>


                            <div>
                                <x-label for="status" value="{{ __('Status') }}" class="mb-1" :required="true"/>
                                <select name="status" id="status" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select a status</option>
                                    @foreach($status as $dt)
                                        <option value="{{ $dt }}" {{ request('filter.status') === $dt ? 'selected' : '' }}>{{$dt}}</option>
                                    @endforeach
                                </select>
                            </div>



                            <div>
                                <x-label for="user_id_assigned_to" value="{{ __('Assigned To') }}" class="mb-1" :required="true"/>
                                <select name="user_id_assigned_to" id="user_id_assigned_to" class="select2 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Note assigned to...</option>
                                    @foreach(\App\Models\User::all() as $user)
                                        <option value="{{ $user->id }}" {{ request('filter.status') === 'OPEN' ? 'selected' : '' }}>{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>




                            <div>
                                <x-label for="due_date" value="Due Date" :required="true" />
                                <x-input id="due_date" name="due_date" class="block mt-1 w-full" type="date" />
                            </div>

                        </div>

                        <div class="grid grid-cols-1 mb-8 pb-8 md:grid-cols-1 lg:grid-cols-1 gap-4 mt-4" style="padding-left: 50px !important; padding-right: 50px !important;">


                            <div>
                                <label for="description" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Detail Notes/Remarks</label>
                                <textarea id="description" name="description" rows="4" class="block p-2.5 w-full text-sm text-gray-900 bg-gray-50 rounded-lg border border-gray-300 focus:ring-blue-500 focus:border-blue-500 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" placeholder="Write your thoughts here..."></textarea>
                            </div>

                            <div>
                                <x-label for="attachment_one" value="Any Attachment (Scanned Copy)" :required="false" />
                                <x-input id="attachment_one" name="attachment_one" class="block mt-1 w-full" type="file" />
                            </div>

                            <div class="flex items-center justify-end mt-1">
                                <button type="submit" class="inline-flex items-center px-4 py-2 bg-red-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-red-700 focus:bg-red-700 active:bg-red-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150" id="submit-btn">
                                    Save
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
