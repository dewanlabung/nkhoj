@foreach(['success' => 'bg-green-50 text-green-700', 'error' => 'bg-red-50 text-red-700'] as $_key => $_class)
@if(session($_key))<p role="status" class="{{ $_class }} rounded-xl px-4 py-3 text-sm">{{ session($_key) }}</p>@endif
@endforeach
@if($errors->any())<p role="alert" class="bg-red-50 text-red-700 rounded-xl px-4 py-3 text-sm">{{ $errors->first() }}</p>@endif
