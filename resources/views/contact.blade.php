@extends('layouts.app')

@section('body')
<header>
  @include('partials.header')
</header>
<main id="top">
  @include('sections.contact')
</main>
@include('partials.footer')
@endsection
