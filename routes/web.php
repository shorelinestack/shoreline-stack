<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Route};
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use App\Support\ConsultationSlot;
use App\Services\CustomerSecurity;

Route::get('/status', [\App\Http\Controllers\StatusController::class, 'page']);

Route::get('/admin/login', function () {
    if (CustomerSecurity::accessMode() !== 'inquiry') return redirect('/login');
    if (Auth::check()) return redirect('/admin');
    return Inertia::render('Site', [
        'section'=>'login', 'appVersion'=>config('app.version'), 'emailAvailable'=>false,
    ]);
});

Route::post('/admin/login', function (Request $request) {
    abort_unless(CustomerSecurity::accessMode() === 'inquiry', 404);
    $credentials = $request->validate(['email'=>'required|email','password'=>'required|string']);
    if (!Auth::attempt($credentials + ['is_admin'=>true,'is_active'=>true])) {
        throw ValidationException::withMessages(['email'=>'Check your email address and password.']);
    }
    $request->session()->forget('security');
    $request->session()->regenerate();
    return redirect()->intended('/admin');
})->middleware(['guest','throttle:6,1,login:']);

require __DIR__.'/accounts.php';
require __DIR__.'/inquiries.php';
require __DIR__.'/customers.php';
require __DIR__.'/catalog.php';
require __DIR__.'/admin.php';
require __DIR__.'/work.php';
require __DIR__.'/collaboration.php';

Route::post('/signup', function(Request $request){
    $fields = $request->validate([
        ...\App\Support\CustomerDetails::rules($request),
        'name'=>'required|string|max:100',
        'email'=>'required|email|max:254|unique:users',
        'password'=>'required|string|min:12|max:72|confirmed',
    ]);
    $user = DB::transaction(function () use ($fields) {
        $user = new User;
        \App\Support\CustomerDetails::save($user, $fields);
        return $user;
    });
    Auth::login($user);
    $request->session()->forget('security');
    $request->session()->regenerate();
    if (CustomerSecurity::emailAvailable()) {
        event(new \Illuminate\Auth\Events\Registered($user));
    }
    return redirect('/profile');
})->middleware(['guest','throttle:5,1,signup:']);

Route::post('/login', function(Request $request){
    if (!Auth::attempt($request->validate(['email'=>'required|email','password'=>'required|string']) + ['is_active'=>true])) {
        throw ValidationException::withMessages(['email'=>'Check your email address and password.']);
    }
    $request->session()->forget('security');
    $request->session()->regenerate();
    return redirect()->intended('/profile');
})->middleware(['guest','throttle:6,1,login:']);

Route::post('/logout', function(Request $request){
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/');
});

Route::get('/requests/create', fn () => Inertia::render('Requests', ['creating' => true]))
    ->middleware('auth')->name('requests.create');

Route::post('/requests', function(Request $request){
    if ($request->user()) {
        $request->merge($request->user()->only('name', 'email'));
    }
    $data=$request->validate([
        'name'=>'required|string|max:100','email'=>'required|email|max:254',
        'message'=>'required|string|max:4000','website'=>'prohibited',
        'type'=>'required|in:consultation,quote,support',
        'platform'=>'exclude_unless:type,consultation|required|in:Google Meet,Microsoft Teams,Zoom',
        'preferred_at'=>'exclude_unless:type,consultation|required|date_format:Y-m-d\TH:i',
    ]);
    unset($data['website']);
    if ($data['type']==='consultation') {
        $when = ConsultationSlot::fromEastern($data['preferred_at'], now()->toImmutable());
        if (!$when) {
            throw ValidationException::withMessages(['preferred_at'=>'Choose a future start time between 8 AM and 9:30 PM Eastern.']);
        }
        $data['preferred_at']=$when;
    }
    $admins = DB::table('users')->where('is_admin', true)->where('is_active', true)->limit(2)->pluck('id');
    $data['employee_id'] = $admins->count() === 1 ? $admins->first() : null;
    $id = DB::table('inquiries')->insertGetId($data+['user_id'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
    app(\App\Services\StudioMail::class)->inquiry($id, $data['email']);
    return redirect(Auth::check() ? '/requests' : '/contact')->with('received',$data['type'])->with('reference', sprintf('INQ-%05d', $id));
})->middleware('throttle:6,1,inquiry:');

Route::get('/portfolio/{slug}', function (Request $request, string $slug) {
    return Inertia::render('Site', [
        'appVersion' => config('app.version'),
        'section' => 'project',
        'projectSlug' => $slug,
        'member' => $request->user()?->only('id','name','email','is_admin'),
    ]);
})->whereIn('slug', ['shoreline-stack', 'ember-oak', 'stockflow-api', 'stockflow-web']);

Route::get('/{section?}',function(Request $request,string $section='home'){
    $pages=['home','services','technologies','process','pricing','about','faq','contact','signup','login','requests','inbox','portfolio','privacy'];
    if ($request->has('page') && in_array($request->query('page'),$pages,true)) {
        return redirect('/'.$request->query('page'));
    }
    if ($section==='contact' && Auth::check()) {
        return to_route('requests.create', $request->only('type', 'service'));
    }
    if (CustomerSecurity::accessMode() === 'inquiry' && $section==='portal') {
        if (Auth::check()) return redirect('/admin');
        return Inertia::render('Site', ['section'=>'portal','appVersion'=>config('app.version')]);
    }
    if ($section==='portal') return redirect(Auth::check() ? '/profile' : '/login');
    abort_unless(in_array($section,$pages,true),404);
    if ($section==='inbox') abort_unless($request->user()?->is_admin,403);
    if ($section==='requests' && !Auth::check()) return redirect('/login');
    if (Auth::check() && in_array($section,['signup','login'])) return redirect('/profile');
    return Inertia::render($section === 'requests' ? 'Requests' : 'Site',[
        'appVersion' => config('app.version'),
        'emailAvailable'=>CustomerSecurity::emailAvailable(),
        'section'=>$section,
        'member'=>$request->user()?->only('id','name','email','is_admin'),
        'received'=>session('received'), 'reference'=>session('reference'),
        'requests'=>$section==='inbox' ? DB::table('inquiries')->latest()->get() : ($section==='requests' ? DB::table('inquiries')->where('user_id',Auth::id())->latest()->get(['id','type','message','platform','preferred_at','created_at','status'])
            ->map(function ($row) {
                $row->status = match ($row->status) {
                    'contacted' => 'Contacted', 'consultation_scheduled' => 'Consultation scheduled',
                    'estimating' => 'Preparing estimate', 'estimate_sent' => 'Estimate ready',
                    'converted' => 'Project created', 'awaiting_customer' => 'Awaiting your reply',
                    'archived', 'closed', 'spam' => 'Closed', default => 'Received',
                };
                return $row;
            }) : []),
    ]);
});
