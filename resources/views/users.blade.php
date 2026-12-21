@extends('layout')
@section('title','Users')
@section('body')
<div class="heading"><h1>Users</h1><button class="button" data-open="invite"><i data-lucide="plus"></i>Invite user</button></div>
<section class="panel scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead><tbody>
@foreach($members as $m)
<tr><td>{{ $m->name }}</td><td>{{ $m->email }}</td><td>{{ $m->role }}</td><td><span class="pill {{ $m->active?'Active':'Deactivated' }}">{{ $m->active?'Active':'Deactivated' }}</span></td><td>{{ $m->last_login_at??'—' }}</td>
<td>@if($m->user_id===$user->id)You @elseif($member->role==='Owner'||$m->role!=='Owner')<button class="textlink" data-open="member{{ $m->id }}">Manage</button>@endif</td></tr>
@endforeach
@foreach($invites as $iv)<tr><td>—</td><td>{{ $iv->email }}</td><td>{{ $iv->role }}</td><td><span class="pill Invited">{{ $iv->expires_at<now()->toDateTimeString()?'Expired':'Invited' }}</span></td><td>—</td><td>
@if($member->role==='Owner'||$iv->role!=='Owner')<form class="row" method="post" action="/invitations/{{ $iv->id }}">@csrf<button class="plain" name="action" value="resend">Resend</button><button class="textlink" name="action" value="revoke">Revoke</button></form>@endif</td></tr>@endforeach
</tbody></table></section>
@foreach($members->push(null) as $m)
<dialog id="{{ $m?'member'.$m->id:'invite' }}"><form class="stack" method="post" action="/users{{ $m?'/'.$m->id:'' }}">@csrf
<h2>{{ $m->name??'Invite user' }}</h2>
@if(!$m)<label>Email address<input type="email" required name="email"></label>@endif
<label>Role<select name="role"><option>Admin</option>@if($member->role==='Owner')<option @selected(($m->role??'')==='Owner')>Owner</option>@endif</select></label>
@if($m)<label>Status<select name="active"><option value="1">Active</option><option value="0" @selected(!$m->active)>Deactivated</option></select></label>@endif
<div class="actions"><button class="button">{{ $m?'Save changes':'Send invitation' }}</button><button type="button" class="button secondary" data-close>Cancel</button></div></form></dialog>
@endforeach
@endsection
