<?php

use Illuminate\Support\Facades\{Artisan, DB, Hash, Validator};

Artisan::command('medcare:admin {username} {email}', function (string $username, string $email) {
    $name = $this->ask('Administrator name');
    $password = $this->secret('Password (10–72 characters)');
    $data = compact('username', 'email', 'name', 'password');
    $validation = Validator::make($data, [
        'name' => 'required|string|max:120',
        'username' => 'required|alpha_dash:ascii|max:80|unique:users',
        'email' => 'required|email|max:255|unique:users',
        'password' => 'required|string|min:10|max:72',
    ]);
    if ($validation->fails()) {
        foreach ($validation->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    DB::transaction(function () use ($data) {
        $id = DB::table('users')->insertGetId(array_replace($data, [
            'password' => Hash::make($data['password']), 'role' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        \App\Inventory::audit('admin_created', 'users', $id);
    });
    $this->info('Administrator account created.');

    return 0;
})->purpose('Create an administrator with a privately entered password');
