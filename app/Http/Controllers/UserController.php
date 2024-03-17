<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class UserController extends Controller
{

//    public function __construct()
//    {
//        $this->middleware('role:Super-Admin');
////            ->only(['create', 'index', 'store', 'edit', 'update']);
//    }

    public function index(Request $request)
    {
        // Set a default value for perPage, and ensure it's an integer
        $perPage = (int)($request->input('perPage', 100));

        // List of allowed 'perPage' values
        $allowedPerPageValues = [5, 10, 50, 100, 200, 300, 400, 500, 1000, 2000, 5000]; // Add more values as needed

        // Ensure the requested 'perPage' value is in the allowed list
        if (!in_array($perPage, $allowedPerPageValues)) {
            $perPage = 100; // Default value if requested 'perPage' is not allowed
        }

        /// QueryBuilder for fetching users with filters and pagination
        $users = QueryBuilder::for(User::class)
            ->with(['roles', 'permissions', 'branch']) // Eager load relationships
            ->allowedFilters([
                'users.username',
                AllowedFilter::exact('branch.id'),
                AllowedFilter::callback('role', function ($query, $roleName) {
                    $query->whereHas('roles', function ($query) use ($roleName) {
                        $query->where('name', $roleName);
                    });
                }),
            ])
            ->orderBy('users.created_at', 'DESC') // Order by creation date
            ->paginate($perPage)
            ->withQueryString();

        // Retrieve distinct circles from Branch model
//        $circles = Branch::groupBy('circle')->get();

        // Return the view with users and circles data
        return view('users.index', compact('users'));
    }


    //
    public function create()
    {
        $roles = Role::where('name', '!=', 'Super-Admin')->pluck('name', 'id');

        return view('users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'username' => 'required|string|unique:users',
            'email' => 'required|email|unique:users',
            'branch_id' => 'required',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|exists:roles,id',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'username' => $request->username,
            'branch_id' => $request->branch_id,
            'password' => Hash::make($request->password),
        ]);

        $role = Role::find($request->role);
        $user->assignRole($role);

        session()->flash('status', 'User has been successfully added into database.');

        return to_route('users.index');
    }

    public function edit(User $user, Request $request)
    {
        return view('users.edit', compact('user'));
    }

    public function update(User $user, Request $request)
    {
        $this->validate($request, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'username' => 'required|string|max:255|unique:users,username,' . $user->id,
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        // Retrieve all permission IDs from the database to ensure they exist.
        $permissionIds = $request->input('permissions', []);
        $existingPermissionIds = Permission::whereIn('id', $permissionIds)->pluck('id')->toArray();

        // Compare requested permission IDs with existing ones to ensure they all exist.
        $invalidPermissions = array_diff($permissionIds, $existingPermissionIds);
        if (!empty($invalidPermissions)) {
            // You can handle invalid permissions here, e.g., return an error response.
            return back()->withErrors(['permissions' => 'One or more permissions are invalid.'])->withInput();
        }

        $user->update($request->only(['name', 'email', 'username', 'status']));
        $user->syncPermissions($existingPermissionIds);

        session()->flash('status', 'User has been updated successfully.');
        return to_route('users.edit', ['user' => $user]);
    }

}
