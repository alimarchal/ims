<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class UserController extends Controller implements HasMiddleware
{

//    public function __construct()
//    {
//        $this->middleware('role:Super-Admin');
////            ->only(['create', 'index', 'store', 'edit', 'update']);
//    }

    public static function middleware(): array
    {
        return [

            new Middleware('role_or_permission:meetings-access|meeting-view|meeting-edit', only: ['index']),
            new Middleware('role_or_permission:meeting-edit', only: ['edit']),
            new Middleware('role_or_permission:meeting-view', only: ['show']),
        ];
    }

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
                AllowedFilter::exact('status'),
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
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'designation' => 'required',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|exists:roles,id',
        ]);


        $user = User::create([
            'name' => $request->name,
            'branch_id' => $request->branch_id,
            'email' => $request->email,
            'username' => $request->username,
            'designation' => $request->designation,
            'password' => Hash::make($request->password),
            'qualification' => $request->qualification,
            'mobile_no' => $request->mobile_no,
            'emergency_mobile_no' => $request->emergency_mobile_no,
            'joining_date' => $request->joining_date,
            'status' => $request->status,
        ]);

        $role = Role::find($request->role);
        $user->assignRole($role);

        session()->flash('status', 'User has been successfully created.');

        return to_route('users.index');
    }

    public function edit(User $user, Request $request)
    {
        return view('users.edit', compact('user'));
    }

    public function update(User $user, Request $request)
    {

        $request->validate([
            'name' => 'required',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'designation' => 'required',
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        if ($request->input('pwd')) {
            $request->merge(['password' => Hash::make($request->input('pwd'))]);
        }

        $oldStatus = $user->status;

        // Update user data
        $user->update($request->all());
        // If status changed to inactive
        if ($oldStatus !== 'inactive' && $user->status === 'inactive') {
            // Revoke all of the user's tokens/sessions
            $user->tokens()->delete();

            $logout = DB::table('sessions')->whereUserId($user->id)->delete();
            // If using session authentication, you might need to clear sessions:
            // \Session::getHandler()->destroy($user->id);
        }
        $permissions = array_map('intval', $request->input('permissions', []));
        $user->syncPermissions($permissions);

        session()->flash('success', 'User has been updated successfully.');
        return to_route('users.edit', $user->id);
    }

}
