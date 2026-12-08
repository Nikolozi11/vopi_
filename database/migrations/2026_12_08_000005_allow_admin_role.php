<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** users.role-ს (student/teacher/parent) უმატებს მნიშვნელობას "admin". */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            return;
        }

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $col = DB::selectOne("SHOW COLUMNS FROM `users` LIKE 'role'");
            $type = $col->Type ?? '';
            if (! str_starts_with(strtolower($type), 'enum(') || str_contains($type, "'admin'")) {
                return; // არ არის enum ან admin უკვე არსებობს
            }
            $newType = preg_replace('/\)$/', ",'admin')", $type);
            $null = ($col->Null ?? 'YES') === 'YES' ? 'NULL' : 'NOT NULL';
            $default = $col->Default !== null ? " DEFAULT '" . str_replace("'", "''", $col->Default) . "'" : ($null === 'NULL' ? ' DEFAULT NULL' : '');
            DB::statement("ALTER TABLE `users` MODIFY `role` {$newType} {$null}{$default}");
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role::text = ANY (ARRAY['student'::text, 'teacher'::text, 'parent'::text, 'admin'::text]))");
        }
    }

    public function down(): void
    {
        // განზრახ ცარიელია: არსებული admin ჩანაწერები არ უნდა დაზიანდეს
    }
};
