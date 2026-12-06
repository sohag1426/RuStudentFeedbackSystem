<?php

namespace App\Http\Controllers;

use App\Models\StudentGroup;
use App\Models\StudentGroupMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelReader;

class StudentGroupMemberController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(StudentGroup $student_group)
    {
        return view('teacher.group-members', [
            'student_group' => $student_group,
            'student_group_members' => $student_group->members,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(StudentGroup $student_group)
    {
        return view('teacher.group-members-create', ['student_group' => $student_group]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request, StudentGroup $student_group)
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt'],
        ]);

        // The reader picks its parser from the file extension. CSV files are
        // often detected as text/plain, so decide the extension explicitly.
        $uploaded = $request->file('excel_file');
        $extension = strtolower($uploaded->getClientOriginalExtension());
        $extension = in_array($extension, ['xlsx', 'xls'], true) ? $extension : 'csv';

        $file = $uploaded->storeAs('group_members', Str::random(40).'.'.$extension);

        $path = Storage::path($file);

        $rows = SimpleExcelReader::create($path)->getRows()->toArray();

        // A student may be in only one section of a session; otherwise they
        // would get feedback events for two sections.
        $takenElsewhere = StudentGroupMember::whereIn('group_id', $student_group->siblings()->select('id'))
            ->pluck('group_id', 'student_id');
        $skipped = [];

        foreach ($rows as $row) {
            $keys_found = array_keys($row);
            $expected_keys = [
                'student_id',
                'name',
            ];
            $key_diff = array_diff($expected_keys, $keys_found);
            if (count($key_diff)) {
                continue;
            }

            $studentId = trim((string) $row['student_id']);

            if ($takenElsewhere->has($studentId)) {
                $skipped[] = $studentId;

                continue;
            }

            StudentGroupMember::updateOrCreate(
                [
                    'department_id' => $request->user()->department_id,
                    'group_id' => $student_group->id,
                    'student_id' => $studentId,
                ],
                ['name' => trim((string) $row['name'])]
            );
        }

        Storage::delete($file);

        $redirect = redirect()->route('student_groups.index');

        if ($skipped) {
            return $redirect->with('info', count($skipped).' student(s) were not added because they already belong to another section of this session: '.implode(', ', array_slice($skipped, 0, 20)).(count($skipped) > 20 ? ' ...' : ''));
        }

        return $redirect;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, StudentGroupMember $student_group_member)
    {
        if ($request->user()->department_id == $student_group_member->department_id) {
            $student_group_member->delete();
        }

        return redirect()->route('student_groups.student_group_members.index', ['student_group' => $student_group_member->group_id]);
    }
}
