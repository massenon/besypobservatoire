@extends('errors.layout')
@section('code', '419')
@section('titre', "Session expirée")
@section('message', "Votre session a expiré par sécurité. Reconnectez-vous pour continuer.")
@section('actions')<a href="{{ route('login') }}" class="bp-btn bp-btn-primary">Se reconnecter</a>@endsection
