{{--
    Layout of every VideoCore admin page. Extend it instead of layouts.admin:

        @extends('videocore::admin.layout')
        @section('videocore-title', __('videocore::library.title'))
        @section('videocore-actions') ...buttons... @endsection   (optional)
        @section('videocore-content') ...page body... @endsection

    The host layout already prints session('message') (success) and validation errors. This layout adds
    the package's own flashes: session('videocore_status') (success), session('videocore_notice')
    (info) and session('videocore_error') (danger).
--}}
@extends('layouts.admin')
@section('content')

    @include('videocore::admin.partials.page-header', [
        'title' => trim($__env->yieldContent('videocore-title')),
        'actions' => trim($__env->yieldContent('videocore-actions')),
    ])
    @include('videocore::admin.partials.flash')

    @yield('videocore-content')

@endsection
