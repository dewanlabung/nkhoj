@extends('layouts.app')
@section('shell', 'off')
@section('title', 'Unsubscribed')

@section('content')
<div class="max-w-md mx-auto text-center py-20">
    <div class="text-5xl mb-4">✅</div>
    <h1 class="text-2xl font-black text-gray-900 mb-2">Unsubscribed</h1>
    <p class="text-gray-500">You have been successfully unsubscribed from the nkhoj newsletter.</p>
    <a href="/" class="mt-6 inline-block px-6 py-3 bg-brand-500 hover:bg-brand-600 text-white font-semibold rounded-xl transition-colors text-sm">Back to nkhoj</a>
</div>
@endsection
