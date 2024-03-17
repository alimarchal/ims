@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">Branch Details</div>

                <div class="card-body">
                    <!-- Display branch details -->
                    <div class="form-group"><strong>Branch Custom Code:</strong> {{ $branch->branch_custom_code }}</div>
                    <div class="form-group"><strong>Name:</strong> {{ $branch->name }}</div>
                    <div class="form-group"><strong>Acronym:</strong> {{ $branch->acronym }}</div>
                    <div class="form-group"><strong>Sub Company Name:</strong> {{ $branch->sub_company_name }}</div>
                    <div class="form-group"><strong>Short Name:</strong> {{ $branch->short_name }}</div>
                    <div class="form-group"><strong>Telephone:</strong> {{ $branch->telephone }}</div>
                    <div class="form-group"><strong>Cell Phone:</strong> {{ $branch->cell_phone }}</div>
                    <div class="form-group"><strong>City:</strong> {{ $branch->city }}</div>
                    <div class="form-group"><strong>Address:</strong> {{ $branch->address }}</div>
                    <div class="form-group"><strong>Country:</strong> {{ $branch->country }}</div>
                    <div class="form-group"><strong>Status:</strong> {{ $branch->status }}</div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
