@extends('layouts.admin')

@section('title', 'Add member')
@section('page-title', 'Add member')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('admin.members.index') }}">Members</a></li>
    <li class="breadcrumb-item active" aria-current="page">Add</li>
@endsection

@section('content')
    {{-- `data-confirm-create` turns on the pre-submit check and the naming
         confirmation in member-form.js. Deliberately NOT `data-confirm`, which
         is the application-wide handler for destructive actions and would show
         a second, generic dialog on top of this one. --}}
    <form method="POST"
          action="{{ route('admin.members.store') }}"
          enctype="multipart/form-data"
          data-confirm-create
          data-club-name="{{ \App\Models\CompanyClubSetting::current()->name() }}"
          novalidate>
        @csrf

        @include('admin.members._form', ['member' => null])

        {{-- Sticks to the bottom of the viewport. The form is long enough
             now that a save button parked below six sections is a scroll away
             from wherever the operator is working. --}}
        <div class="member-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i>Create member
            </button>
            <a href="{{ route('admin.members.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <span class="text-muted small ms-auto d-none d-md-inline">
                Only name, mobile, designation, joining date and status are required.
            </span>
        </div>

        <p class="text-muted small mt-2 mb-0">
            The Member ID is generated automatically using the configured prefix
            (<code>{{ config('members.code.prefix') }}</code>) and the next number in sequence.
        </p>
    </form>
@endsection
