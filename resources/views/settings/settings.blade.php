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
                        link="{{ route('users.index') }}"
                        number="{{ \App\Models\User::count() }}"
                        title="Users"
                        imageSrc="{{ url('icons-images/users.png') }}"
                        imageAlt="Users"
                />

                <x-card
                        link="{{ route('permissions.index') }}"
                        number="{{ \Spatie\Permission\Models\Permission::count() }}"
                        title="Permissions"
                        imageSrc="{{ url('icons-images/permissions.png') }}"
                        imageAlt="Permissions"
                />

                <x-card
                        link="{{ route('roles.index') }}"
                        number="{{ \Spatie\Permission\Models\Role::count() }}"
                        title="Roles"
                        imageSrc="{{ url('icons-images/roles.png') }}"
                        imageAlt="Roles"
                />


                <x-card
                        link="{{ route('branch.index') }}"
                        number="{{ \App\Models\Branch::count() }}"
                        title="Branches"
                        imageSrc="{{ url('icons-images/branches.png') }}"
                        imageAlt="Branches"
                />

                <x-card
                        link="{{ route('course.index') }}"
                        number="{{ \App\Models\Course::count() }}"
                        title="Courses"
                        imageSrc="{{ url('icons-images/course.png') }}"
                        imageAlt="Courses"
                />

                <x-card
                        link="{{ route('certificateCategory.index') }}"
                        number="{{ \App\Models\CertificateCategory::count() }}"
                        title="Certificate Category"
                        imageSrc="{{ url('icons-images/certificate.png') }}"
                        imageAlt="Certificates Category"
                />


                <x-card
                        link="{{ route('instituteClass.index') }}"
                        number="{{ \App\Models\InstituteClass::count() }}"
                        title="Class Rooms"
                        imageSrc="{{ url('icons-images/classrooms.png') }}"
                        imageAlt="Class Rooms"
                />
            </div>

        </div>
    </div>
</x-app-layout>
