<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The organisation's Sub Admin accounts (from subadmin.xlsx) and their zones.
 *
 *   php artisan db:seed --class=SubAdminUsersSeeder
 *
 * Safe to re-run: an email that already exists is skipped and left
 * unchanged. The accounts have no password: they sign in with an emailed
 * OTP, or use "Forgot password" to set one.
 */
class SubAdminUsersSeeder extends Seeder
{
    /** @var list<array<string, string>> */
    private const SUB_ADMINS = [
        ['name' => 'AMROHA MPD', 'nick' => 'AMROHA MPD', 'email' => 'mccamrohabbdlp.vlc@gmail.com', 'phone' => '+919258105071', 'zone' => '1', 'address' => 'Vllage - Damdola', 'city' => 'Bijnor', 'state' => 'UP', 'pincode' => '246734'],
        ['name' => 'ASROHI MPD', 'nick' => 'ASROHI MPD', 'email' => 'mccasrohibbdlp.vlc@gmail.com', 'phone' => '+919258195076', 'zone' => '2', 'address' => 'Village Asrohi, Near Karhal', 'city' => 'Mainpuri', 'state' => 'UP', 'pincode' => '205264'],
        ['name' => 'BISAULI MPD', 'nick' => 'BISAULI MPD', 'email' => 'mccbisaulidlp@gmail.com', 'phone' => '+919520998550', 'zone' => '1', 'address' => 'BANJARIYA ROAD BISAULI', 'city' => 'BADAUN', 'state' => 'Uttar Pradesh', 'pincode' => '243720'],
        ['name' => 'Bakewar MPD', 'nick' => 'Bakewar MPD', 'email' => 'bakewarmcc@gmail.com', 'phone' => '+919258195072', 'zone' => '3', 'address' => 'Saray Narottam, Ujhiyani', 'city' => 'Etawah', 'state' => 'Uttar Pradesh', 'pincode' => '206128'],
        ['name' => 'CHHIBRAMAU MPD', 'nick' => 'CHHIBRAMAU MPD', 'email' => 'mccchhibramau01@gmail.com', 'phone' => '+919520450254', 'zone' => '3', 'address' => 'Village - Birahimpur Rajapur road Chhibramau', 'city' => 'KANNAUJ', 'state' => 'UP', 'pincode' => '209721'],
        ['name' => 'JAHANABAD MPD', 'nick' => 'JAHANABAD MPD', 'email' => 'mccjahanabaad@gmail.com', 'phone' => '+918923923579', 'zone' => '3', 'address' => 'KORA JAHANABAD', 'city' => 'FATEHPUR', 'state' => 'Uttar Pradesh', 'pincode' => '212659'],
        ['name' => 'KASGANJ MPD', 'nick' => 'KASGANJ MPD', 'email' => 'kashganj.vlc@gmail.com', 'phone' => '+918923923576', 'zone' => '2', 'address' => 'KASGANJ', 'city' => 'KASGANJ', 'state' => 'UP', 'pincode' => '207123'],
        ['name' => 'KUTHOND MPD', 'nick' => 'KUTHOND MPD', 'email' => 'mcckuthond@gmail.com', 'phone' => '+919258195075', 'zone' => '3', 'address' => 'KUTHOND', 'city' => 'JALAUN', 'state' => 'Uttar Pradesh', 'pincode' => '285125'],
        ['name' => 'PIHANI MPD', 'nick' => 'PIHANI MPD', 'email' => 'mccpihani@gmail.com', 'phone' => '+919520750583', 'zone' => '2', 'address' => 'PIHANI', 'city' => 'HARDOI', 'state' => 'UTTAR PRADESH', 'pincode' => '241406'],
        ['name' => 'RASDHAN MPD', 'nick' => 'RASDHAN MPD', 'email' => 'mccrasdhaan@gmail.com', 'phone' => '+919520998552', 'zone' => '3', 'address' => 'Village - Dubki Tehseel Sikandra', 'city' => 'Kanpur Dehat', 'state' => 'Uttar Pradesh', 'pincode' => '209715'],
        ['name' => 'SANDILA MPD', 'nick' => 'SANDILA MPD', 'email' => 'mccsandilabbmf@gmail.com', 'phone' => '+917617772790', 'zone' => '1', 'address' => 'H\'2 Phase-1 Industrial Aria,UPSIDC,Dandila,Hardoi,Uttar Pradesh', 'city' => 'SANDILA', 'state' => 'UP', 'pincode' => '241204'],
        ['name' => 'SAWAIJPUR MPD', 'nick' => 'SAWAIJPUR MPD', 'email' => 'mccsawaijpur@gmail.com', 'phone' => '+917451843211', 'zone' => '2', 'address' => 'SAWAIJPUR', 'city' => 'Hardoi', 'state' => 'Uttar Pradesh', 'pincode' => '241123'],
        ['name' => 'TIKAIT NAGAR', 'nick' => 'TIKAIT NAGAR', 'email' => 'mcctikaitnagarr@gmail.com', 'phone' => '+919520998551', 'zone' => '3', 'address' => 'TIKAIT NAGAR', 'city' => 'BARABANKI', 'state' => 'Uttar Pradesh', 'pincode' => '225415'],
        ['name' => 'ALIGANJ MPD', 'nick' => 'ALIGANJ MPD', 'email' => 'mccaliganj10bholebaba@gmail.com', 'phone' => '+919258195072', 'zone' => '3', 'address' => 'ALIGANJ', 'city' => 'ETAH', 'state' => 'Uttar Pradesh', 'pincode' => '207247'],
        ['name' => 'ANOOPSHAHAR MPD', 'nick' => 'ANOOPSHAHAR MPD', 'email' => 'mccanoopsaharbbdlp@gmail.com', 'phone' => '+919258195073', 'zone' => '1', 'address' => 'ANOOPSHAHAR', 'city' => 'BULANDSHAHAR', 'state' => 'UP', 'pincode' => '203390'],
    ];

    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        foreach (self::SUB_ADMINS as $row) {
            $existing = User::where('email', $row['email'])->first();
            if ($existing !== null) {
                $this->command?->warn("Skipped {$row['email']}: already exists as {$existing->role->value}.");

                continue;
            }

            DB::transaction(function () use ($row) {
                $user = new User([
                    'name' => $row['name'],
                    'nick_name' => $row['nick'],
                    'email' => $row['email'],
                    'phone_no' => $row['phone'],
                    'address_line' => $row['address'],
                    'city' => $row['city'],
                    'state' => $row['state'],
                    'pincode' => $row['pincode'],
                ]);
                $user->role = Role::SubAdmin;
                $user->save();
                $user->zones()->attach(Zone::withTrashed()->firstOrCreate(['name' => $row['zone']])->id);
            });

            $this->command?->info("Sub Admin created: {$row['name']} <{$row['email']}>, zone {$row['zone']}");
        }
    }
}
