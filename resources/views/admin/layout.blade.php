{{--
    Layout of every VideoCore admin page (Blade admin driver). It extends the host layout named in
    videocore.admin.blade.layout (default layouts.admin) and fills its "content" section. Pages extend it:

        @extends('videocore::admin.layout')
        @section('videocore-title', __('videocore::library.title'))
        @section('videocore-actions') ...buttons... @endsection   (optional)
        @section('videocore-content') ...page body... @endsection

    The host layout already prints session('message') (success) and validation errors. This layout adds
    the package's own flashes: session('videocore_status') (success), session('videocore_notice')
    (info) and session('videocore_error') (danger).
--}}
@extends(config('videocore.admin.blade.layout', 'layouts.admin'))
@section('content')

    @include('videocore::admin.partials.page-header', [
        'title' => trim($__env->yieldContent('videocore-title')),
        'actions' => trim($__env->yieldContent('videocore-actions')),
    ])
    @include('videocore::admin.partials.flash')

    @yield('videocore-content')

@endsection
