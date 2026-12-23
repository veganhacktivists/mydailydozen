<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Logins are lowercased from here on. Stops at the unique index, changing nothing, if two accounts differ only by case.
    public function up()
    {
        DB::table('users')->whereRaw('email <> lower(email)')->update(['email' => DB::raw('lower(email)')]);
    }

    public function down()
    {
        //
    }
};
