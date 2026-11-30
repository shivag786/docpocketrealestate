@extends('layouts.admin')

@section('title', 'Edit ' . $member->member_code)
@section('page-title', 'Edit member')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('admin.members.index') }}">Members</a></li>
    <li class="breadcrumb-item">
        <a href="{{ route('admin.members.show', $member) }}">{{ $member->member_code }}</a>
    </li>
    <li class="breadcrumb-item active" aria-current="page">Edit</li>
@endsection

@section('content')
    <div class="alert alert-light border d-flex align-items-center gap-2 small">
        <i class="bi bi-hash"></i>
        <div>
            Member ID <strong>{{ $member->member_code }}</strong> is permanent and cannot be changed.
            Sections below start closed &mdash; open only the one you need to correct.
        </div>
    </div>

    <form method="POST" action="{{ route('admin.members.update', $member) }}" enctype="multipart/form-data" novalidate>
        @csrf
        @method('PUT')

        @include('admin.members._form')

        <div class="member-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i>Save changes
            </button>
            <a href="{{ route('admin.members.show', $member) }}" class="btn btn-outline-secondary">Cancel</a>

            {{-- Every section posts on every save, open or closed, so a
                 collapsed panel is not a partial update. Said plainly, because
                 a form that hides fields invites the opposite assumption. --}}
            <span class="text-muted small ms-auto d-none d-md-inline" data-dirty-note>
                Collapsed sections are still saved exactly as they are.
            </span>
        </div>
    </form>
@endsection
