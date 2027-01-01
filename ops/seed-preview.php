<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$expected = realpath(base_path('private/local-staging/preview.sqlite'));
if (!$expected || !$app->environment('staging') || config('mail.default') !== 'array'
    || DB::getDriverName() !== 'sqlite' || realpath(DB::getDatabaseName()) !== $expected) {
    throw new RuntimeException('Only the local staging database may be populated.');
}

// Insert directly so the preview never dispatches email or billing events.
$login = dirname($expected).'/customer-login.txt';
$password = bin2hex(random_bytes(14));
$now = now()->toImmutable();
$add = function ($table, $data, $created, $updated = null) {
    return DB::table($table)->insertGetId($data + ['created_at'=>$created, 'updated_at'=>$updated ?? $created]);
};
$seeded = DB::transaction(function () use ($now, $add, $password, $login) {
    DB::statement('CREATE TABLE IF NOT EXISTS local_fixtures (batch TEXT PRIMARY KEY)');
    if (DB::table('local_fixtures')->where('batch','studio-v1')->exists()) return false;
    if (file_exists($login)) throw new RuntimeException('A preview customer credential file already exists.');
    DB::table('local_fixtures')->insert(['batch'=>'studio-v1']);
    $contacts = [
        ['Maya Chen','Tideglass Ceramics','Retail','Asbury Park','Prefers email. Confirm changes before the weekend market.'],
        ['Noah Reed',null,null,null,'Available for a call after 5 PM Eastern.'],
        ['Elena Torres','Copper Finch Bakery','Food service','Red Bank','Review the ordering flow on a phone.'],
        ['Miles Patel','Orchard Lane Repairs','Home services','Edison','Dispatch team uses Android tablets.'],
        ['Avery Shaw',null,null,null,'Send a short handover guide.'],
        ['Jordan Ellis','Harborlight Books','Bookselling','Hoboken','Author events remain available during updates.'],
        ['Priya Nair',null,null,null,'Waiting for samples before quoting.'],
        ['Theo Brooks','Juniper Trail Design','Design','Montclair','Past engagement. Account paused at customer request.'],
    ];
    $people = [];
    foreach ($contacts as $i=>[$name,$company,$industry,$city,$notes]) {
        $email = strtolower(explode(' ',$name)[0]).'@shoreline-demo.test';
        $people[$i] = compact('name','email');
        $at = $now->subDays(100-$i);
        $id = $add('users', $people[$i]+[
            'password'=>Hash::make($i===0 ? $password : bin2hex(random_bytes(24))),
            'email_verified_at'=>$i===6 ? null : $at, 'is_active'=>$i!==7, 'is_admin'=>false,
            'phone'=>sprintf('732-555-01%02d',$i), 'admin_notes'=>$notes,
        ], $at);
        $people[$i]['user_id']=$id;
        if ($company) $add('organizations', [
            'owner_id'=>$id, 'name'=>$company, 'industry'=>$industry, 'city'=>$city,
            'address'=>(10+$i).' Example Lane', 'region'=>'NJ', 'country'=>'United States',
            'website'=>'https://'.strtolower(str_replace(' ','',$company)).'.example.test',
            'phone'=>sprintf('732-555-015%d',$i),
        ], $at);
    }
    // Customer, age in days, title, request, USD, outcome, latest update, invoices.
    $jobs = [
        [7,80,'Design portfolio refresh','Rebuild the case study grid and compress gallery images.',600,'completed','All case studies are live. The handover guide is ready.',[['Deposit',180,true],['Final balance',420,true]]],
        [0,60,'Product image repair','Fix rotated thumbnails in the mobile product catalog.',150,'completed','The thumbnail repair is live on all product pages.',[['Completed repair',150,true]]],
        [4,47,'Podcast archive','Move my archive to a searchable site with a public feed.',850,'declined',null,[]],
        [3,34,'Dispatch calendar','Sync scheduled service calls with our dispatch calendar.',1200,'on_hold','Waiting on a sample calendar export before mapping the remaining fields.',[['Deposit',360,true]]],
        [2,28,'Custom cake ordering','Add pickup windows and a custom cake request form.',900,'in_review','The order form is ready. Please review the holiday pickup rules.',[['Deposit',270,true],['Review milestone',300,false]]],
        [0,16,'Inventory sync','Import daily stock counts from our shop into the website.',1500,'in_progress','The import now flags unknown SKUs. Sample stock counts match the shop export.',[['Deposit',450,true],['Import milestone',450,false]]],
        [1,10,'Portfolio contact form','Repair my contact form and improve mobile validation.',200,'in_progress','I reproduced the issue and added inline validation.',[]],
        [5,8,'Book signing registration','Add an event calendar with capacity limits and waitlists.',800,'pending','Work can begin once the initial deposit is received.',[['Deposit',240,false]]],
        [0,5,'Wholesale price list','Generate a printable wholesale price list from my store catalog.',350,'offered',null,[]],
        [4,3,'Podcast feed repair','Repair the existing podcast feed without migrating the archive.',175,'offered',null,[]],
    ];
    foreach ($jobs as $n=>[$i,$days,$title,$scope,$price,$state,$update,$bills]) {
        $at=$now->subDays($days);
        $owner=$people[$i]['user_id'];
        $outcome=match($state){'offered'=>'pending','declined'=>'declined',default=>'converted'};
        $decision=$at->addDays(2);
        $inquiry=$add('inquiries',$people[$i]+[
            'type'=>'quote','message'=>$scope,'status'=>$state==='offered'?'estimating':'closed',
            'admin_notes'=>'Scope reviewed with the customer.',
        ],$at,$decision);
        $recent=$state==='completed'?$at->addDays(17):$now->subHours(12+$n);
        $project=$add('projects',[
            'user_id'=>$owner,'title'=>$title,'status'=>$outcome==='converted'?$state:'pending',
            'start_date'=>$state==='pending'?null:$at->addDays(3)->toDateString(),
            'admin_notes'=>encrypt('Review the agreed scope before accepting additional requests.', false),
        ],$at,$recent);
        $estimate=$add('estimates',[
            'user_id'=>$owner,'project_id'=>$project,'inquiry_id'=>$inquiry,'title'=>$title,'scope'=>$scope,'amount_cents'=>$price*100,
            'terms'=>$price<=250?'Payment on completion.':'30% deposit. Agreed milestones and remaining balance due at completion.',
            'due_date'=>$at->addDays($days>45?20:42)->toDateString(),
            'status'=>$outcome,'decided_at'=>$state==='offered'?null:$decision,
        ],$at->addDay(),$decision);
        if ($outcome!=='converted') continue;
        if ($state!=='pending') $add('project_updates',[
            'project_id'=>$project,'body'=>'I’ve started the work and confirmed the requirements.','status'=>'in_progress',
        ],$at->addDays(3));
        $add('project_updates',['project_id'=>$project,'body'=>$update,'status'=>$state],$recent);
        foreach ($bills as $k=>[$label,$amount,$paid]) {
            $issued=$label==='Deposit'?$decision:$recent;
            $url="https://invoices.example.test/preview/$project/$k";
            $add('payments',[
                'project_id'=>$project,'label'=>$label,'amount_cents'=>$amount*100,'invoice_url'=>$url,
                'invoice_key'=>hash('sha256',parse_url($url,PHP_URL_PATH)),
                'paid_at'=>$paid?$issued->addHours(6):null,
            ],$issued,$paid?$issued->addHours(6):$issued);
        }
    }
    $people[8]=['name'=>'Ben Rivera','email'=>'ben@shoreline-demo.test'];
    $people[9]=['name'=>'Grace Kim','email'=>'grace@shoreline-demo.test'];
    foreach ([
        [6,64,'quote','contacted','Could you turn my weekly order spreadsheet into a dashboard?'],
        [8,24,'consultation','new','I would like to discuss a booking system for my photography studio.'],
        [2,6,'support','new','Can you add a pickup option for Saturday mornings?'],
        [9,3,'quote','new','Our agency needs help moving a client site from Drupal to WordPress.'],
        [0,1,'quote','new','Can you email me a daily report of products with fewer than five units left?'],
    ] as [$i,$hours,$type,$status,$message]) {
        $at=$now->subHours($hours);
        $call=$type==='consultation';
        $add('inquiries',$people[$i]+compact('type','status','message')+[
            'platform'=>$call?'Google Meet':null,
            'preferred_at'=>$call?$now->setTimezone('America/New_York')->addDays(3)->setTime(14,30)->utc():null,
        ],$at);
    }
    return true;
});
if ($seeded) {
    umask(0077);
    file_put_contents($login, "Local preview only\nEmail: maya@shoreline-demo.test\nPassword: $password\n");
}
echo $seeded ? "Fictional records added.\n" : "Already seeded. No records changed.\n";
