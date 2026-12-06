@extends ('laraview.layouts.sideNavLayout')

@section('title')
    Edit Student Group
@endsection

@section('pageCss')
@endsection

@section('activeLink')
    @php
        $active_menu = '3';
        $active_link = '1';
    @endphp
@endsection

@section('sidebar')
    @include('teacher.sidebar')
@endsection

@section('contentTitle')
    <h3>Edit Student Group</h3>
@endsection

@section('content')
    <div class="card">

        <div class="card-body">

            <p class="text-danger">* required field</p>

            <div class="row">

                <div class="col-sm-6">

                    <form id="quickForm" autocomplete="off" method="POST"
                        action="{{ route('student_groups.update', ['student_group' => $student_group]) }}">

                        @csrf

                        @method('PUT')

                        <!--session-->
                        <div class="form-group">
                            <label for="session"><span class="text-danger">*</span>Session</label>
                            <select name="session" id="session" class="form-control @error('session') is-invalid @enderror" required>
                                <option value="">Select Session</option>
                                @foreach ($sessions ?? \App\Services\SessionService::getDropdownSessions($student_group->session) as $sessionOption)
                                    <option value="{{ $sessionOption }}" {{ old('session', $student_group->session) == $sessionOption ? 'selected' : '' }}>
                                        {{ $sessionOption }}
                                    </option>
                                @endforeach
                            </select>
                            @error('session')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                        <!--/session-->

                        <!--section-->
                        <div class="form-group">
                            <label for="section">Section <small class="text-muted">(optional: only if this session is split into sections)</small></label>
                            <select name="section" id="section" class="form-control @error('section') is-invalid @enderror">
                                <option value="">No section</option>
                                @foreach (\App\Models\StudentGroup::SECTIONS as $sectionOption)
                                    <option value="{{ $sectionOption }}" {{ old('section', $student_group->section) == $sectionOption ? 'selected' : '' }}>Section {{ $sectionOption }}</option>
                                @endforeach
                            </select>
                            @error('section')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                        <!--/section-->

                        <button type="submit" class="btn btn-dark">Submit</button>

                    </form>

                </div>
                <!--/col-sm-6-->

            </div>
            <!--/row-->

        </div>
        <!--/card-body-->

    </div>
@endsection

@section('pageJs')
@endsection
