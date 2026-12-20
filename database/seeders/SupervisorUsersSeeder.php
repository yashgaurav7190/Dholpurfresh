<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The organisation's supervisors (from supervisor.xlsx), each under their
 * Sub Admin and with their routes. Run SubAdminUsersSeeder first.
 *
 *   php artisan db:seed --class=SupervisorUsersSeeder
 *
 * Safe to re-run: an email or supervisor ID that already exists is skipped
 * and left unchanged. A supervisor whose Sub Admin or routes are missing is
 * skipped with a warning. The accounts have no password: they sign in with an
 * emailed OTP, or use "Forgot password" to set one.
 *
 * Left out on purpose: the 5 supervisors of ISLAMNAGAR (no such Sub Admin).
 */
class SupervisorUsersSeeder extends Seeder
{
    /** @var array<string, list<array<string, mixed>>> Sub Admin email => supervisors */
    private const SUPERVISORS = [
        // BISAULI MPD
        'mccbisaulidlp@gmail.com' => [
            ['id' => '001579', 'name' => 'ABDHESH', 'email' => 'abdheshyadav@gmail.com', 'phone' => '+918384827740', 'address' => 'BISAULI', 'city' => 'BADAUN', 'state' => 'Uttar Pradesh', 'pincode' => '243720', 'routes' => ['1', '2', '5']],
            ['id' => '700792', 'name' => 'Ashish yadav', 'email' => 'yadavashish151019980@gmail.com', 'phone' => '+917060059248', 'address' => 'Bisauli', 'city' => 'Bisauli', 'state' => 'UP', 'pincode' => '243720', 'routes' => ['16', '19', '23']],
            ['id' => '001484', 'name' => 'HARISHANKAR', 'email' => 'harishankaryaduvanshi19@gmail.com', 'phone' => '+918006601497', 'address' => 'bhaisroli , post- saitua , dis. sambhal', 'city' => 'babrala', 'state' => 'up', 'pincode' => '243751', 'routes' => ['4', '25', '9']],
            ['id' => '064700', 'name' => 'Khudiram yadav', 'email' => 'ky453714@gmail.com', 'phone' => '+919627316079', 'address' => 'Bisauli', 'city' => 'Badaun', 'state' => 'UP', 'pincode' => '243720', 'routes' => ['13', '14', '20', '10']],
            ['id' => '110800', 'name' => 'Kuldeep yadav', 'email' => 'kuleep010792@gmail.com', 'phone' => '+917906379241', 'address' => 'Bisauli', 'city' => 'Badaun', 'state' => 'UP', 'pincode' => '243720', 'routes' => ['18', '22', '24']],
            ['id' => '001212', 'name' => 'PRAVEEN KUMAR', 'email' => 'praveen759484@gmail.com', 'phone' => '+917464849475', 'address' => 'jahanpur', 'city' => 'SAMBHAL', 'state' => 'UP', 'pincode' => '202527', 'routes' => ['3', '11', '7']],
            ['id' => '000657', 'name' => 'SHAILENDRA KUMAR', 'email' => 'shalandrayadav710@gmail.com', 'phone' => '+919936021834', 'address' => 'MUDIYA KHEDA', 'city' => 'MIRJAPUR', 'state' => 'Uttar Pradesh', 'pincode' => '244410', 'routes' => ['12', '6']],
            ['id' => '001469', 'name' => 'UPKAR BANSAL', 'email' => 'upkarbansal85@gmail.com', 'phone' => '+919897918535', 'address' => 'chandousi', 'city' => 'SAMBHAL', 'state' => 'UP', 'pincode' => '244412', 'routes' => ['15', '17', '21', '8']],
        ],
        // TIKAIT NAGAR
        'mcctikaitnagarr@gmail.com' => [
            ['id' => '000002', 'name' => 'ABHISHEK VERMA', 'email' => 'amanverma18705@gmail.com', 'phone' => '+919554003324', 'address' => 'NAUBASTA KOTHI BARABANKI', 'city' => 'BARABANKI', 'state' => 'UP', 'pincode' => '225119', 'routes' => ['3', '13']],
            ['id' => '000004', 'name' => 'ADARSH SINGH', 'email' => 'adarshsingh@gmail.com', 'phone' => '+917618068978', 'address' => 'AYODHA', 'city' => 'BARABANKI', 'state' => 'UP', 'pincode' => '225402', 'routes' => ['9']],
            ['id' => '000007', 'name' => 'GYANENDRA SINGH', 'email' => 'gyanendrasingh@gmail.com', 'phone' => '+919918847871', 'address' => 'barabanki', 'city' => 'BARABANKI', 'state' => 'UP', 'pincode' => '225403', 'routes' => ['1', '12', '6']],
            ['id' => '001370', 'name' => 'PRAVEEN KUMAR', 'email' => 'pravinkumar9yyyy@gmail.com', 'phone' => '+919149395468', 'address' => 'PURWA CHHABA MADHADAS PUR', 'city' => 'AURAIYA', 'state' => 'UP', 'pincode' => '206255', 'routes' => ['4', '2', '8', '11']],
            ['id' => '654251', 'name' => 'Rohit Pal', 'email' => 'rpal28395@gmail.com', 'phone' => '+917393955017', 'address' => 'Village- Gajipur Post Samsapur', 'city' => 'Sitapur', 'state' => 'Uttar Pradesh', 'pincode' => '261403', 'routes' => ['5', '7', '14']],
        ],
        // AMROHA MPD
        'mccamrohabbdlp.vlc@gmail.com' => [
            ['id' => '001287', 'name' => 'AKASH CHAUDHARY', 'email' => 'akashchaudhary2554@gmail.com', 'phone' => '+918920551545', 'address' => 'MCC AMROHA', 'city' => 'BIJNOR', 'state' => 'UP', 'pincode' => '246734', 'routes' => ['10', '25', '12B']],
            ['id' => '001102', 'name' => 'ANKIT SHARMA', 'email' => 'ankitsharma081988@gmail.com', 'phone' => '+919012077204', 'address' => 'NOORPUR', 'city' => 'MORADABAD', 'state' => 'UP', 'pincode' => '244235', 'routes' => ['5', '22', '24']],
            ['id' => '001582', 'name' => 'MANVEER SINGH', 'email' => 'manveersingh0011997@gmail.com', 'phone' => '+919720872641', 'address' => 'NOORPUR', 'city' => 'BIJNOR', 'state' => 'UP', 'pincode' => '246734', 'routes' => ['2', '12', '23']],
            ['id' => '001577', 'name' => 'Prem Shankar', 'email' => 'purushottamy019@gmail.com', 'phone' => '+919528482937', 'address' => 'NOORPUR', 'city' => 'BIJNOR', 'state' => 'UP', 'pincode' => '246734', 'routes' => ['6', '9', '15']],
            ['id' => '001005', 'name' => 'lalooram', 'email' => 'lalaramyadav985@gmail.com', 'phone' => '+917830920099', 'address' => 'NOORPUR', 'city' => 'BIJNOR', 'state' => 'UP', 'pincode' => '202421', 'routes' => ['1', '7', '8', '14']],
        ],
        // KUTHOND MPD
        'mcckuthond@gmail.com' => [
            ['id' => '000123', 'name' => 'ANIL KUMAR', 'email' => 'anilyadav694@gmail.com', 'phone' => '+919520778264', 'address' => 'SAGRA , CHAKAR NAGAR', 'city' => 'ETAWAH', 'state' => 'UP', 'pincode' => '206125', 'routes' => ['9', '16', '12B']],
            ['id' => '000124', 'name' => 'ANIL KUMAR PAL', 'email' => 'anilkumar73557910@gmail.com', 'phone' => '+919258195075', 'address' => 'SHIVRAJPUR', 'city' => 'KANPUR NAGAR', 'state' => 'UP', 'pincode' => '209205', 'routes' => ['9', '12', '20', '16', '4', '10B', '5', '2', '3', '1', '15B', '8', '7', '12B', '7B', '6']],
            ['id' => '008664', 'name' => 'BRAJENDRA KUMAR', 'email' => 'brajendrar308@gmail.com', 'phone' => '+918650678017', 'address' => 'CHILMILAIYA SIKANDERPUR KANNAUJ', 'city' => 'KANNAUJ', 'state' => 'UP', 'pincode' => '209729', 'routes' => ['5', '10B', '1', '8']],
            ['id' => '001482', 'name' => 'GAURAV KUMAR', 'email' => 'gauravkumar429@gmail.com', 'phone' => '+917985137734', 'address' => 'PURWA AJEET', 'city' => 'auraiya', 'state' => 'up', 'pincode' => '206243', 'routes' => ['12', '7B']],
            ['id' => '001454', 'name' => 'KOMAL PAL', 'email' => 'komalpal7238@gmail.com', 'phone' => '+916387330935', 'address' => 'GAHOBA JIDAULI', 'city' => 'KANPUR DEHAT', 'state' => 'UP', 'pincode' => '209303', 'routes' => ['4', '6', '3']],
            ['id' => '000712', 'name' => 'NEERAJ YADAV', 'email' => 'neerajyadav070599@gmail.com', 'phone' => '+917985820193', 'address' => 'SUJGAWAN BHOGNIPUR KANPUR DEHAT', 'city' => 'PUKHRAYA', 'state' => 'UP', 'pincode' => '209115', 'routes' => ['7', '15B', '20']],
        ],
        // Bakewar MPD
        'bakewarmcc@gmail.com' => [
            ['id' => '001435', 'name' => 'ANKIT', 'email' => 'ankitup11111998@gmail.com', 'phone' => '+918009331587', 'address' => 'GANESH PUR', 'city' => 'MAINPURI', 'state' => 'UP', 'pincode' => '206302', 'routes' => ['7', '18', '26']],
            ['id' => '114428', 'name' => 'BRAJMOHAN', 'email' => 'brajmohan1322@gmail.com', 'phone' => '+918543883497', 'address' => 'niwada anni post annta kanpur dehat', 'city' => 'kanpur dehat', 'state' => 'Uttar Pradesh', 'pincode' => '209202', 'routes' => ['31']],
            ['id' => '004752', 'name' => 'HARENDRA YADAV', 'email' => 'harendrayadav1600@gmail.com', 'phone' => '+919315766680', 'address' => 'KASETI ETAH', 'city' => 'ETAH', 'state' => 'UP', 'pincode' => '207001', 'routes' => ['4', '6', '9']],
            ['id' => '001121', 'name' => 'MADAN PAL', 'email' => 'madanpal8322@gmail.com', 'phone' => '+918920128312', 'address' => 'SEMRA CHAURAHA', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241301', 'routes' => ['1', '15', '27', '18B', '31']],
            ['id' => '001106', 'name' => 'SANJAY KUMAR', 'email' => 'sanjayyadavyadav794@gmail.com', 'phone' => '+919695234605', 'address' => 'KANPUR DEHAT', 'city' => 'KANPUR DEHAT', 'state' => 'UP', 'pincode' => '209121', 'routes' => ['3', '5', '30', '11']],
            ['id' => '003213', 'name' => 'Shishupal Singh', 'email' => 'shishupalsingh817193@gmail.com', 'phone' => '+919258195072', 'address' => 'Shikohabad', 'city' => 'Firozabad', 'state' => 'Uttar Pradesh', 'pincode' => '205135', 'routes' => ['1', '2', '3', '4', '5', '6', '7', '9', '11', '12', '15', '16', '18', '26', '27', '28', '29', '30', '31', '18B', '29B']],
            ['id' => '001665', 'name' => 'VINEET KUMAR', 'email' => 'vineetkumarvk350@gmail.com', 'phone' => '+918303881874', 'address' => 'BAKEWAR', 'city' => 'ETAWAH', 'state' => 'Uttar Pradesh', 'pincode' => '206250', 'routes' => ['28', '16']],
            ['id' => '001107', 'name' => 'kADITYA KUMAR', 'email' => 'aditya786@gmail.com', 'phone' => '+919415099260', 'address' => 'KHIMSEPUR', 'city' => 'FARRUKHABAD', 'state' => 'UP', 'pincode' => '209743', 'routes' => ['12', '29', '29B', '17']],
        ],
        // RASDHAN MPD
        'mccrasdhaan@gmail.com' => [
            ['id' => '000353', 'name' => 'ATUL KUMAR', 'email' => 'dwivediradha963@gmail.com', 'phone' => '+917355708252', 'address' => 'SALEMPUR', 'city' => 'HARDOI', 'state' => 'UTTAR PRADESH', 'pincode' => '241406', 'routes' => ['2']],
            ['id' => '001190', 'name' => 'KESHAV YADAV', 'email' => 'anushkayadav14402@gmail.com', 'phone' => '+916306320441', 'address' => 'ALMAPUR', 'city' => 'KANNAUJ', 'state' => 'UTTAR PRADESH', 'pincode' => '209732', 'routes' => ['5', '13', '1', '11']],
            ['id' => '001511', 'name' => 'OM MISHRA', 'email' => 'ommishra86011@gmail.com', 'phone' => '+919336597886', 'address' => 'ALAIYAPUR', 'city' => 'KASHGANJ', 'state' => 'UTTAR PRADESH', 'pincode' => '207243', 'routes' => ['6', '7', '14', '3']],
            ['id' => '000009', 'name' => 'RAVI PRAKASH SUKLA', 'email' => 'ravishukla34940@gmail.com', 'phone' => '+919956263800', 'address' => 'Manpur', 'city' => 'Sitapur', 'state' => 'UTTAR PRADESH', 'pincode' => '261145', 'routes' => ['1', '2', '3', '4', '5', '6', '7', '14', '12', '11', '13', '10', '8']],
            ['id' => '001420', 'name' => 'SATENDRA SINGH', 'email' => 'satyendra201@gmail.com', 'phone' => '+916395412910', 'address' => 'KHEDA KHURD', 'city' => 'FIROZABAD', 'state' => 'UTTAR PRADESH', 'pincode' => '209142', 'routes' => ['4', '10', '12', '8']],
        ],
        // CHHIBRAMAU MPD
        'mccchhibramau01@gmail.com' => [
            ['id' => '001254', 'name' => 'Ankit Solanki', 'email' => 'ankit0096solanki@gmail.com', 'phone' => '+917752845251', 'address' => 'V S Cold storege rajapur road birahaimpur, chhibramau,', 'city' => 'CHHIBRAMAU', 'state' => 'UTTAR PRADESH', 'pincode' => '209721', 'routes' => ['13', '4B']],
            ['id' => '001640', 'name' => 'HARENDRA PRATAP', 'email' => 'harendrapratap68@gmail.com', 'phone' => '+919720114885', 'address' => 'EWTHA', 'city' => 'EWTHA', 'state' => 'Uttar Pradesh', 'pincode' => '209721', 'routes' => ['8B', '12']],
            ['id' => '001271', 'name' => 'Neelesh Kumar', 'email' => 'yadavrajan4150@gmail.com', 'phone' => '+916387135805', 'address' => 'Vill-Sarayan Post Sarayan Bhognipur', 'city' => 'Kanpur Dehat', 'state' => 'UTTAR PRADESH', 'pincode' => '209111', 'routes' => ['14B', '2', '1B']],
            ['id' => '000110', 'name' => 'PARVESH SUKLA', 'email' => 'parveshshukla666@gmail.com', 'phone' => '+919794408765', 'address' => 'SITAPUR', 'city' => 'SITAPUR', 'state' => 'Uttar Pradesh', 'pincode' => '209721', 'routes' => ['5']],
            ['id' => '005659', 'name' => 'PERMANAND MISHRA', 'email' => 'permanandmishra245@gmail.com', 'phone' => '+918009242905', 'address' => 'PIHANI', 'city' => 'HARDOI', 'state' => 'Uttar Pradesh', 'pincode' => '241406', 'routes' => ['4', '9']],
            ['id' => '001234', 'name' => 'Prabal Pratap', 'email' => 'rickybhadauriya67@gmail.com', 'phone' => '+919720385982', 'address' => 'village khurda', 'city' => 'auraiya', 'state' => 'Uttar Pradesh', 'pincode' => '206241', 'routes' => ['11B', '11', '8B', '8']],
            ['id' => '002131', 'name' => 'VINAY', 'email' => 'vk249846@gmail.com', 'phone' => '+918006329705', 'address' => 'vill-Ruppur saray bhikhan post khanauli', 'city' => 'ETAWAH', 'state' => 'UTTAR PRADESH', 'pincode' => '206253', 'routes' => ['3', '7']],
            ['id' => '001210', 'name' => 'YADVENDRA SINGH', 'email' => 'yadvendrasingh10703@gmail.com', 'phone' => '+917454962850', 'address' => 'Vill-TAUDAKPUR POST SANDI ,SAWAYAJPUR HARDOI', 'city' => 'HARDOI', 'state' => 'UTTAR PRADESH', 'pincode' => '241403', 'routes' => ['10', '15', '1']],
            ['id' => '001297', 'name' => 'himanshu pandey', 'email' => 'himanshu13740@gmail.com', 'phone' => '+919889320270', 'address' => 'brahimpur post saurikh kannauj', 'city' => 'CHHIBRAMAU', 'state' => 'Uttar Pradesh', 'pincode' => '209721', 'routes' => ['6', '6B']],
        ],
        // PIHANI MPD
        'mccpihani@gmail.com' => [
            ['id' => '001046', 'name' => 'Arunr Kumar', 'email' => 'arunkumarchandarval@gmail.com', 'phone' => '+919520750583', 'address' => 'Amroha', 'city' => 'amroha', 'state' => 'Uttar Pradesh', 'pincode' => '244251', 'routes' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '11', '12', '14', '15', '16', '17', '18', '19']],
            ['id' => '001621', 'name' => 'Raman Kumar', 'email' => 'ramanmourya108@gmail.com', 'phone' => '+916386317762', 'address' => 'Pipraula kunwarpur', 'city' => 'kheri', 'state' => 'Uttar Pradesh', 'pincode' => '261505', 'routes' => ['1', '5']],
            ['id' => '001589', 'name' => 'Vinay Kumar', 'email' => 'vinaykumar6396829406@gmail.com', 'phone' => '+916396829406', 'address' => 'Nagla Gulab', 'city' => 'Farukhabad', 'state' => 'Uttar Pradesh', 'pincode' => '209652', 'routes' => ['5', '6', '17']],
            ['id' => '001624', 'name' => 'Vivek Bajpai', 'email' => 'vivekbajpay8565@gmail.com', 'phone' => '+919454971933', 'address' => 'Pirpur', 'city' => 'Khire', 'state' => 'Uttar Pradesh', 'pincode' => '262804', 'routes' => ['18', '19']],
            ['id' => '006498', 'name' => 'satya Prakash', 'email' => 'mgspverma@gmail.com', 'phone' => '+919807389092', 'address' => 'Lucknow', 'city' => 'Lucknow', 'state' => 'Uttar Pradesh', 'pincode' => '227202', 'routes' => ['2', '3']],
        ],
        // JAHANABAD MPD
        'mccjahanabaad@gmail.com' => [
            ['id' => '001232', 'name' => 'BRAJ KISHOR', 'email' => 'kbraj@gmail.com', 'phone' => '+919695071366', 'address' => 'Village - Birthua Tehseel Karhal', 'city' => 'Mainpuri', 'state' => 'UTTAR PRADESH', 'pincode' => '205261', 'routes' => ['7', '13', '23', '18']],
            ['id' => '000376', 'name' => 'RAHUL YADAV', 'email' => 'rahulkumar72@gmail.com', 'phone' => '+917054077678', 'address' => 'jhinjhak kanpur dehat', 'city' => 'KANPUR DEHAT', 'state' => 'up', 'pincode' => '209302', 'routes' => ['4', '6', '11']],
            ['id' => '987654', 'name' => 'Suneel Kumar Gupta', 'email' => 'skumarguptakannauj@gmail.com', 'phone' => '+919870996864', 'address' => 'Kannauj', 'city' => 'Kannauj', 'state' => 'UTTAR PRADESH', 'pincode' => '209727', 'routes' => ['1', '3', '4', '6', '7', '11', '13', '14', '15', '17', '18', '20', '21', '22', '23']],
        ],
        // SANDILA MPD
        'mccsandilabbmf@gmail.com' => [
            ['id' => '001448', 'name' => 'CHANDAN DIXIT', 'email' => 'dixitchandan072@gmail.com', 'phone' => '+919696123207', 'address' => 'ATWA ASIGAON POST AATDANPUR DIST HARDOI', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241125', 'routes' => ['7']],
            ['id' => '111541', 'name' => 'MANVENDRA SINGH', 'email' => 'manvendrasinghumari822@gmail.com', 'phone' => '+916306838282', 'address' => 'umari', 'city' => 'up', 'state' => 'uttar pradesh', 'pincode' => '227115', 'routes' => ['10']],
            ['id' => '123526', 'name' => 'ravi singh', 'email' => 'rs4353326@gmail.com', 'phone' => '+917985626591', 'address' => 'amisa', 'city' => 'orai', 'state' => 'uttar pradesh', 'pincode' => '285202', 'routes' => ['4', '22']],
        ],
        // ANOOPSHAHAR MPD
        'mccanoopsaharbbdlp@gmail.com' => [
            ['id' => '001395', 'name' => 'DEVENDRA SINGH', 'email' => 'ds9719926145@gmail.com', 'phone' => '+919719926145', 'address' => 'NAMENI', 'city' => 'KASGANJ', 'state' => 'UP', 'pincode' => '207124', 'routes' => ['6', '7', '9B']],
            ['id' => '001060', 'name' => 'MOHIT GIRI', 'email' => 'mohitgiri789590@gmail.com', 'phone' => '+917895906709', 'address' => 'RAFATPUR BANJRA', 'city' => 'BADAUN', 'state' => 'UP', 'pincode' => '243638', 'routes' => ['2', '3', '4', '10']],
            ['id' => '000969', 'name' => 'ROHIT KUMAR', 'email' => 'rohitananda02@gmail.com', 'phone' => '+919149213960', 'address' => 'IKAUNDA,', 'city' => 'AMROHA', 'state' => 'UP', 'pincode' => '244222', 'routes' => ['1', '4B']],
            ['id' => '000468', 'name' => 'SACHIN YADAV', 'email' => 'yadavsachin1521998@gmail.com', 'phone' => '+919536836290', 'address' => 'SILAHARI', 'city' => 'BADAUN', 'state' => 'UP', 'pincode' => '243638', 'routes' => ['5', '8', '9']],
        ],
        // SAWAIJPUR MPD
        'mccsawaijpur@gmail.com' => [
            ['id' => '001171', 'name' => 'GOPAL CHODHAURY', 'email' => 'gopalchaudhary55555@gmail.com', 'phone' => '+917285815270', 'address' => 'SAWAYAJPUR', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241402', 'routes' => ['8', '9', '10']],
            ['id' => '001568', 'name' => 'HARENDERA', 'email' => 'harendrakbnt@gmail.com', 'phone' => '+918958762323', 'address' => 'SAWAYAJPUR', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241402', 'routes' => ['3', '2', '13']],
            ['id' => '001426', 'name' => 'Jitendra Yadav', 'email' => 'jitendrayadavsaahaj@gmail.com', 'phone' => '+918542922163', 'address' => 'SAWAYAJPUR', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241401', 'routes' => ['4', '12', '18']],
            ['id' => '001386', 'name' => 'SUNDRAM PANDAY', 'email' => 'sundarampandey654@gmail.com', 'phone' => '+918318832738', 'address' => 'SAWAYAJPUR', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241401', 'routes' => ['6', '5', '1']],
            ['id' => '001058', 'name' => 'VINAY PRATAP', 'email' => 'vinay85214747@gmail.com', 'phone' => '+919956338363', 'address' => 'sawaijpur', 'city' => 'HARDOI', 'state' => 'UP', 'pincode' => '241401', 'routes' => ['15', '14', '16']],
        ],
        // ALIGANJ MPD
        'mccaliganj10bholebaba@gmail.com' => [
            ['id' => '005375', 'name' => 'Hitesh Yadav', 'email' => 'hy14071996@gmail.com', 'phone' => '+919411016328', 'address' => 'CHIRRA', 'city' => 'MAINPURI', 'state' => 'Uttar Pradesh', 'pincode' => '205267', 'routes' => ['6', '16']],
            ['id' => '001075', 'name' => 'KAUSHAL VAN', 'email' => 'kashalgoswamirht@gmail.com', 'phone' => '+917983012626', 'address' => 'RAFAT PUR BANJRA KHITAURA', 'city' => 'BUDAUN', 'state' => 'Uttar Pradesh', 'pincode' => '243633', 'routes' => ['1', '4', '1B']],
            ['id' => '000900', 'name' => 'MITHLESH KUMAR', 'email' => 'bantychaudhary1999@gmail.com', 'phone' => '+918650801999', 'address' => 'VILLAGE DADHIYAL', 'city' => 'AMROHA', 'state' => 'Uttar Pradesh', 'pincode' => '244255', 'routes' => ['7', '7B']],
            ['id' => '001372', 'name' => 'SANJEEV BAGHEL', 'email' => 'sanjeevbaghel614@gmail.com', 'phone' => '+919548607305', 'address' => 'DARSHANPUR ETAWAH', 'city' => 'ETAWAH', 'state' => 'Uttar Pradesh', 'pincode' => '206130', 'routes' => ['11', '12', '22']],
        ],
        // ASROHI MPD
        'mccasrohibbdlp.vlc@gmail.com' => [
            ['id' => '660000', 'name' => 'MANISH SHARMA', 'email' => 'manishsharma1993bholebaba@gmail.com', 'phone' => '+918077283092', 'address' => 'MUTAVAI', 'city' => 'AGRA', 'state' => 'up', 'pincode' => '283111', 'routes' => ['10', '17', '19']],
            ['id' => '654987', 'name' => 'MANOJ TIWARI', 'email' => 'manojtiwari3137@gmail.com', 'phone' => '+917080081414', 'address' => 'rajiv nagar ajitmal', 'city' => 'ajitmal auraiya', 'state' => 'up', 'pincode' => '206121', 'routes' => ['19B', '16']],
            ['id' => '012583', 'name' => 'SAURABH YADAV', 'email' => 'saurabhyadav8887935906@gmail.com', 'phone' => '+918887935906', 'address' => 'tirwa', 'city' => 'bangarmau', 'state' => 'up', 'pincode' => '209868', 'routes' => ['21', '12', '15']],
            ['id' => '123456', 'name' => 'SUGAM YADAV', 'email' => 'sugamyadav193@gmail.com', 'phone' => '+917500698702', 'address' => 'kapraita', 'city' => 'etah', 'state' => 'up', 'pincode' => '207001', 'routes' => ['3', '4', '13', '2', '20']],
            ['id' => '654321', 'name' => 'akshay shukla', 'email' => 'akkishukla01999@gmail.com', 'phone' => '+918953574692', 'address' => 'SURAVALI JALAUN', 'city' => 'KUTHOND', 'state' => 'UP', 'pincode' => '285125', 'routes' => ['13']],
        ],
    ];

    public function run(UserManagementService $users): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $masterRoutes = CollectionRoute::pluck('route')->all();
        $created = 0;
        $skipped = 0;

        foreach (self::SUPERVISORS as $ownerEmail => $rows) {
            $owner = User::ofRole(Role::SubAdmin)->where('email', $ownerEmail)->first();

            foreach ($rows as $row) {
                $missing = array_diff($row['routes'], $masterRoutes);
                $problem = match (true) {
                    $owner === null => "Sub Admin {$ownerEmail} not found (run SubAdminUsersSeeder first)",
                    User::where('email', $row['email'])->exists() => 'email already exists',
                    User::where('supervisor_id', $row['id'])->exists() => "supervisor ID {$row['id']} already exists",
                    $missing !== [] => 'routes not in Manage Routes: '.implode(', ', $missing),
                    default => null,
                };
                if ($problem !== null) {
                    $this->command?->warn("Skipped {$row['name']} <{$row['email']}>: {$problem}.");
                    $skipped++;

                    continue;
                }

                DB::transaction(function () use ($users, $owner, $row) {
                    $user = new User([
                        'name' => $row['name'],
                        'email' => $row['email'],
                        'phone_no' => $row['phone'],
                        'supervisor_id' => $row['id'],
                        'address_line' => $row['address'],
                        'city' => $row['city'],
                        'state' => $row['state'],
                        'pincode' => $row['pincode'],
                    ]);
                    $user->role = Role::Supervisor;
                    $user->onboarded_by = $owner->id;
                    $user->save();
                    $users->syncSupervisorRoutes($user, $row['routes']);
                });
                $created++;
            }
        }

        $this->command?->info("Supervisors created: {$created}, skipped: {$skipped}.");
    }
}
