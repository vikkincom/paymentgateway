<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminAccounts
{
    public static function create(string $email, string $name, string $password): User
    {
        $email = Str::lower(trim($email));
        Validator::make(compact('email','name','password'), [
            'email' => ['required','email','max:254','unique:users,email'], 'name' => ['required','string','max:100'],
            'password' => ['required','string','min:12','max:72'],
        ])->validate();
        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'Use a password of up to 72 bytes.']);
        }
        return DB::transaction(function () use ($email,$name,$password) {
            $u = new User(compact('email','name','password'));
            $u->is_admin = true;
            $u->save();
            Gateway::audit(null,'operator','admin.created','Account '.$u->id);
            return $u;
        });
    }
}
