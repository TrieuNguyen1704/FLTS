<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\LearningObjectGenerationRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCourseController
{
    /** Lấy danh sách khóa học kèm thống kê số lượng, dung lượng lưu trữ và phân trang cho quản trị viên. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'lecturer_id' => ['nullable', 'integer', 'exists:users,id'],
            'sort' => ['nullable', 'in:created_at,storage_bytes,students_count,learning_objects_count'],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $query = trim((string) ($data['q'] ?? ''));
        $sort = $data['sort'] ?? 'created_at';
        $direction = $data['direction'] ?? 'desc';
        $perPage = (int) ($data['per_page'] ?? 20);

        $courses = Course::query()
            ->with('lecturer:id,name,email')
            ->withCount(['students', 'classSections', 'documents', 'learningObjects'])
            ->withCount([
                'learningObjects as published_objects_count' => fn ($q) => $q->where('status', 'published'),
                'learningObjects as draft_objects_count' => fn ($q) => $q->where('status', 'draft'),
            ])
            ->withSum('documents as storage_bytes', 'size_bytes')
            ->addSelect([
                'generation_runs_count' => LearningObjectGenerationRun::query()
                    ->selectRaw('COUNT(*)')
                    ->join('learning_objects', 'learning_objects.id', '=', 'learning_object_generation_runs.learning_object_id')
                    ->whereColumn('learning_objects.course_id', 'courses.id'),
            ])
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($matching) use ($query) {
                    $matching->where('name', 'like', "%{$query}%")
                        ->orWhere('code', 'like', "%{$query}%")
                        ->orWhereHas('lecturer', fn ($lecturer) => $lecturer
                            ->where('name', 'like', "%{$query}%")
                            ->orWhere('email', 'like', "%{$query}%"));
                });
            })
            ->when($data['lecturer_id'] ?? null, fn ($builder, $lecturerId) => $builder->where('lecturer_id', $lecturerId))
            ->orderBy($sort, $direction)
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'courses' => collect($courses->items())->map(fn (Course $course) => [
                'id' => $course->id,
                'code' => $course->code,
                'name' => $course->name,
                'created_at' => $course->created_at?->toISOString(),
                'lecturer' => $course->lecturer ? [
                    'id' => $course->lecturer->id,
                    'name' => $course->lecturer->name,
                    'email' => $course->lecturer->email,
                ] : null,
                'students_count' => (int) ($course->students_count ?? 0),
                'class_sections_count' => (int) ($course->class_sections_count ?? 0),
                'documents_count' => (int) ($course->documents_count ?? 0),
                'storage_bytes' => (int) ($course->storage_bytes ?? 0),
                'learning_objects_count' => (int) ($course->learning_objects_count ?? 0),
                'published_objects_count' => (int) ($course->published_objects_count ?? 0),
                'draft_objects_count' => (int) ($course->draft_objects_count ?? 0),
                'generation_runs_count' => (int) ($course->generation_runs_count ?? 0),
            ])->values(),
            'pagination' => [
                'current_page' => $courses->currentPage(),
                'last_page' => $courses->lastPage(),
                'per_page' => $courses->perPage(),
                'total' => $courses->total(),
            ],
        ]);
    }
}
