<?php

namespace App\Http\Controllers;

use App\Inventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Validation\{Rule, ValidationException};

class ManagementController extends Controller
{
    public function catalog(Request $request, string $type)
    {
        $query = $type === 'items' ? Inventory::stock()->orderBy('i.name') : DB::table($type)->orderBy('name');
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->limit(120, '').'%';
            $query->where(function ($q) use ($type, $term) {
                $q->where($type === 'items' ? 'i.name' : 'name', 'like', $term);
                if ($type === 'items') {
                    $q->orWhere('i.code', 'like', $term);
                }
            });
        }
        if (in_array($request->query('status'), ['1', '0'], true)) {
            $query->where($type === 'items' ? 'i.active' : 'active', (int) $request->query('status'));
        }

        return view('catalog', ['type' => $type, 'rows' => $query->paginate(15)->withQueryString()]);
    }

    public function catalogForm(string $type, ?int $id = null)
    {
        $record = $id ? DB::table($type)->find($id) : null;
        abort_if($id && ! $record, 404);
        $categories = $type === 'items'
            ? DB::table('categories')->where(fn ($q) => $q->where('active', true)->orWhere('id', $record->category_id ?? 0))->orderBy('name')->get()
            : collect();

        return view('catalog-form', compact('type', 'record', 'categories'));
    }

    public function saveCatalog(Request $request, string $type, ?int $id = null)
    {
        $rules = ['active' => 'required|boolean', 'name' => ['required', 'string', 'max:160']];
        if ($type === 'items') {
            $rules += [
                'code' => ['required', 'string', 'max:60', Rule::unique('items')->ignore($id)],
                'category_id' => 'required|integer|exists:categories,id', 'unit' => 'required|string|max:50',
                'reorder_level' => 'required|integer|min:0|max:1000000', 'expiry_tracked' => 'required|boolean',
                'description' => 'nullable|string|max:1500',
            ];
        } else {
            $rules['name'][] = Rule::unique($type)->ignore($id);
            $rules += $type === 'categories' ? ['description' => 'nullable|string|max:1500'] : [
                'contact_person' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255', 'address' => 'nullable|string|max:255',
                'delivery_schedule' => 'nullable|string|max:255',
            ];
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($type, $data, $id) {
            $original = $id ? DB::table($type)->lockForUpdate()->find($id) : null;
            abort_if($id && ! $original, 404);
            if ($type === 'items' && $original && (bool) $original->expiry_tracked !== (bool) $data['expiry_tracked']
                && DB::table('stock_batches')->where('item_id', $id)->exists()) {
                throw ValidationException::withMessages(['expiry_tracked' => 'Create a new item code to change expiry tracking after receiving batches.']);
            }
            if ($type === 'items' && (int) ($original->category_id ?? 0) !== (int) $data['category_id']
                && ! DB::table('categories')->where('active', true)->find($data['category_id'])) {
                throw ValidationException::withMessages(['category_id' => 'Select an active category.']);
            }
            if ($original) {
                DB::table($type)->where('id', $id)->update($data + ['updated_at' => now()]);
            } else {
                $id = DB::table($type)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
            }
            Inventory::audit($original ? 'updated' : 'created', $type, $id, ['name' => $data['name'], 'active' => (bool) $data['active']]);
        });

        return redirect('/catalog/'.$type)->with('status', 'Record saved.');
    }

    public function users(Request $request)
    {
        $term = '%'.$request->string('q')->limit(120, '').'%';
        $rows = DB::table('users')->where(fn ($q) => $q->where('name', 'like', $term)
            ->orWhere('username', 'like', $term)->orWhere('email', 'like', $term))
            ->orderBy('name')->paginate(15)->withQueryString();

        return view('users', compact('rows'));
    }

    public function userForm(?int $id = null)
    {
        $record = $id ? DB::table('users')->find($id) : null;
        abort_if($id && ! $record, 404);

        return view('user-form', compact('record'));
    }

    public function saveUser(Request $request, ?int $id = null)
    {
        $data = $request->validate(AccessController::profileRules() + [
            'username' => ['required', 'alpha_dash:ascii', 'max:80', Rule::unique('users')->ignore($id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'role' => 'required|in:admin,staff', 'active' => 'required|boolean',
            'password' => [($id ? 'nullable' : 'required'), 'string', 'min:10', 'max:72'],
        ]);
        if ($id === auth()->id() && ($data['role'] !== 'admin' || ! $data['active'])) {
            throw ValidationException::withMessages(['role' => 'You cannot deactivate or remove your own administrator role.']);
        }
        DB::transaction(function () use ($id, $data) {
            $original = $id ? DB::table('users')->lockForUpdate()->find($id) : null;
            abort_if($id && ! $original, 404);
            if (empty($data['password'])) {
                unset($data['password']);
            } else {
                $data['password'] = Hash::make($data['password']);
                $data['remember_token'] = null;
            }
            if ($original) {
                if ($original->email !== $data['email']) {
                    $data['email_verified_at'] = null;
                }
                DB::table('users')->where('id', $id)->update($data + ['updated_at' => now()]);
                if (! $data['active'] || isset($data['password'])) {
                    DB::table('sessions')->where('user_id', $id)->delete();
                }
            } else {
                $id = DB::table('users')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
            }
            Inventory::audit($original ? 'user_updated' : 'user_created', 'users', $id, [
                'role' => $data['role'], 'active' => (bool) $data['active'],
            ]);
        });

        return redirect('/users')->with('status', 'User saved.');
    }

    public function permissions(Request $request)
    {
        $query = DB::table('permission_requests as p')->join('users as u', 'u.id', '=', 'p.requester_id')
            ->leftJoin('users as r', 'r.id', '=', 'p.reviewer_id')
            ->select('p.*', 'u.name as requester', 'r.name as reviewer');
        if ($request->user()->role === 'staff') {
            $query->where('p.requester_id', auth()->id());
        }
        $status = $request->query('status', $request->user()->role === 'admin' ? 'pending' : 'all');
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('p.status', $status);
        }
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->limit(120, '').'%';
            $query->where(fn ($q) => $q->where('u.name', 'like', $term)->orWhere('p.request_type', 'like', $term));
        }

        return view('permissions', ['rows' => $query->latest('p.created_at')->paginate(12)->withQueryString(), 'status' => $status]);
    }

    public function requestPermission(Request $request)
    {
        $data = $request->validate(['request_type' => 'required|string|max:100', 'details' => 'required|string|max:2000']);
        DB::transaction(function () use ($data) {
            $id = DB::table('permission_requests')->insertGetId($data + [
                'requester_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            Inventory::audit('request_submitted', 'permission_requests', $id);
        });

        return back()->with('status', 'Request submitted for review.');
    }

    public function decision(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'decision_note' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($data, $id) {
            $changed = DB::table('permission_requests')->where('id', $id)->where('status', 'pending')->update($data + [
                'reviewer_id' => auth()->id(), 'decided_at' => now(), 'updated_at' => now(),
            ]);
            if (! $changed) {
                throw ValidationException::withMessages(['status' => 'This request has already been resolved or is unavailable.']);
            }
            Inventory::audit('request_'.$data['status'], 'permission_requests', $id);
        });

        return back()->with('status', 'Decision recorded.');
    }
}
