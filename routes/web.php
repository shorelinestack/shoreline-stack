<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Route};
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Carbon\CarbonImmutable;

Route::post('/signup', function(Request $request){
    $user = User::create($request->validate([
        'name'=>'required|string|max:100',
        'email'=>'required|email|max:254|unique:users',
        'password'=>'required|string|min:12|max:72|confirmed',
    ]));
    Auth::login($user);
    $request->session()->regenerate();
    return redirect('/portal');
})->middleware(['guest','throttle:5,1']);

Route::post('/login', function(Request $request){
    if (!Auth::attempt($request->validate(['email'=>'required|email','password'=>'required|string']))) {
        throw ValidationException::withMessages(['email'=>'Check your email address and password.']);
    }
    $request->session()->regenerate();
    return redirect('/portal');
})->middleware(['guest','throttle:6,1']);

Route::post('/logout', function(Request $request){
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/');
});

Route::post('/requests', function(Request $request){
    $data=$request->validate([
        'name'=>'required|string|max:100','email'=>'required|email|max:254',
        'message'=>'required|string|max:4000','website'=>'prohibited',
        'type'=>'required|in:consultation,quote,support',
        'platform'=>'exclude_unless:type,consultation|required|in:Google Meet,Microsoft Teams,Zoom',
        'preferred_at'=>'exclude_unless:type,consultation|required|date_format:Y-m-d\TH:i',
    ]);
    unset($data['website']);
    if ($data['type']==='consultation') {
        $when=CarbonImmutable::parse($data['preferred_at'],'America/New_York');
        $minutes=$when->hour*60+$when->minute;
        if ($when->isPast() || $minutes<480 || $minutes>1290 || $minutes%30) {
            throw ValidationException::withMessages(['preferred_at'=>'Choose a future start time between 8 AM and 9:30 PM Eastern.']);
        }
        $data['preferred_at']=$when->utc();
    }
    DB::table('inquiries')->insert($data+['user_id'=>Auth::id(),'created_at'=>now(),'updated_at'=>now()]);
    return redirect('/contact')->with('received',$data['type']);
})->middleware('throttle:6,1');

Route::get('/{section?}',function(Request $request,string $section='home'){
    $pages=['home','services','technologies','process','pricing','about','faq','contact','signup','login','portal','inbox','portfolio','privacy'];
    if ($request->has('page') && in_array($request->query('page'),$pages,true)) {
        return redirect('/'.$request->query('page'));
    }
    abort_unless(in_array($section,$pages,true),404);
    if ($section==='inbox') abort_unless($request->user()?->is_admin,403);
    if ($section==='portal' && !Auth::check()) return redirect('/login');
    if (Auth::check() && in_array($section,['signup','login'])) return redirect('/portal');
    return Inertia::render('Site',[
        'section'=>$section,
        'member'=>$request->user()?->only('id','name','email','is_admin'),
        'received'=>session('received'),
        'requests'=>$section==='inbox' ? DB::table('inquiries')->latest()->get() : ($section==='portal' ? DB::table('inquiries')->where('user_id',Auth::id())->latest()->get(['type','message','platform','preferred_at','created_at']) : []),
    ]);
});
