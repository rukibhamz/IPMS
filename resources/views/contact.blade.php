@foreach(['full_name'=>'Full name','company_name'=>'Company name (optional)','email'=>'Email address','phone'=>'Phone number','address'=>'Address'] as $field=>$label)
<label @if($field==='address')class="wide"@endif>{{ $label }}<input name="{{ $field }}" type="{{ $field==='email'?'email':($field==='phone'?'tel':'text') }}" @required($field!=='company_name') value="{{ $person->$field??old($field) }}"></label>
@endforeach
