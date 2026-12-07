@extends('layouts.app')

@section('title', __('Verify Your Email Address'))

@section('content')
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-body">
                        <h4 class="card-title">{{ __('Verify Your Email Address') }}</h4>
                        @if (session('resent'))
                            <p class="alert alert-success" role="alert">{{ __('A fresh verification link has been sent to your email address') }}</p>
                        @endif
                        <p class="card-text">{{ __('Before proceeding, please check your email for a verification link.') }} {{ __('If you did not receive the email') }},</p>
                        <a href="{{ route('verification.resend') }}">{{ __('click here to request another') }}</a>.
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
