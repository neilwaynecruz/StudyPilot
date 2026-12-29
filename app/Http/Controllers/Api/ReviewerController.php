<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reviewer;
use App\Services\SubjectTopicService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReviewerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()
            ->reviewers()
            ->with(['subject', 'subjectTopics:id,name,parent_id,archived_at']);

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->query('subject_id'));
        }

        if ($request->filled('topic_id')) {
            $topicId = (int) $request->query('topic_id');
            $query->whereHas('subjectTopics', fn ($q) => $q->where('subject_topics.id', $topicId));
        }

        if ($request->filled('confidence_level')) {
            $query->where('confidence_level', $request->query('confidence_level'));
        }

        if ($request->boolean('weak')) {
            $query->whereIn('confidence_level', Reviewer::WEAK_LEVELS);
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('topic', 'like', "%{$term}%")
                    ->orWhere('content', 'like', "%{$term}%");
            });
        }

        $reviewers = $query->latest()->get()->map(fn (Reviewer $r) => $this->formatReviewer($r))->values();

        $weakTopics = $request->user()
            ->reviewers()
            ->with('subject')
            ->weak()
            ->orderByRaw("CASE WHEN confidence_level = 'not_understood' THEN 0 ELSE 1 END")
            ->get()
            ->map(fn (Reviewer $r) => [
                'id' => $r->id,
                'title' => $r->title,
                'topic' => $r->topic,
                'confidence_level' => $r->confidence_level,
                'confidence_label' => $r->confidenceLabel(),
                'subject' => $r->subject ? [
                    'id' => $r->subject->id,
                    'name' => $r->subject->name,
                    'code' => $r->subject->code,
                    'color' => $r->subject->color,
                ] : null,
            ])
            ->values();

        return response()->json([
            'data' => $reviewers,
            'weak_topics' => $weakTopics,
        ]);
    }

    public function store(Request $request, SubjectTopicService $topicService): JsonResponse
    {
        $validated = $this->validateReviewer($request);
        $topicIds = $this->extractTopicIds($request, $topicService, (int) $validated['subject_id']);

        $attachmentPath = null;
        $attachmentName = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store('reviewer-attachments/'.$request->user()->id, 'local');
            $attachmentName = $file->getClientOriginalName();
        }

        $reviewer = $request->user()->reviewers()->create([
            'subject_id' => $validated['subject_id'],
            'title' => $validated['title'],
            'topic' => $validated['topic'],
            'content' => $validated['content'] ?? null,
            'tags' => $this->normalizeTags($validated['tags'] ?? []),
            'confidence_level' => $validated['confidence_level'],
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        if ($topicIds !== null) {
            $reviewer->subjectTopics()->sync($topicIds);
        }

        $reviewer->load(['subject', 'subjectTopics:id,name,parent_id,archived_at']);

        return response()->json([
            'message' => 'Reviewer created successfully.',
            'data' => $this->formatReviewer($reviewer),
        ], 201);
    }

    public function show(Request $request, Reviewer $reviewer): JsonResponse
    {
        abort_if($reviewer->user_id !== $request->user()->id, 404);
        $reviewer->load(['subject', 'subjectTopics:id,name,parent_id,archived_at']);

        return response()->json(['data' => $this->formatReviewer($reviewer)]);
    }

    public function update(Request $request, Reviewer $reviewer, SubjectTopicService $topicService): JsonResponse
    {
        abort_if($reviewer->user_id !== $request->user()->id, 404);

        $validated = $this->validateReviewer($request);
        $topicIds = $this->extractTopicIds($request, $topicService, (int) $validated['subject_id']);

        $data = [
            'subject_id' => $validated['subject_id'],
            'title' => $validated['title'],
            'topic' => $validated['topic'],
            'content' => $validated['content'] ?? null,
            'tags' => $this->normalizeTags($validated['tags'] ?? []),
            'confidence_level' => $validated['confidence_level'],
        ];

        if ($request->hasFile('attachment')) {
            if ($reviewer->attachment_path) {
                Storage::disk('local')->delete($reviewer->attachment_path);
            }
            $file = $request->file('attachment');
            $data['attachment_path'] = $file->store('reviewer-attachments/'.$request->user()->id, 'local');
            $data['attachment_name'] = $file->getClientOriginalName();
        } elseif ($request->boolean('remove_attachment') && $reviewer->attachment_path) {
            Storage::disk('local')->delete($reviewer->attachment_path);
            $data['attachment_path'] = null;
            $data['attachment_name'] = null;
        }

        $oldSubjectId = $reviewer->subject_id;
        $reviewer->update($data);
        if ($topicIds !== null) {
            $reviewer->subjectTopics()->sync($topicIds);
        } elseif ($oldSubjectId !== $reviewer->subject_id) {
            $reviewer->subjectTopics()->detach();
        }
        $reviewer->load(['subject', 'subjectTopics:id,name,parent_id,archived_at']);

        return response()->json([
            'message' => 'Reviewer updated successfully.',
            'data' => $this->formatReviewer($reviewer),
        ]);
    }

    public function markReviewed(Request $request, Reviewer $reviewer): JsonResponse
    {
        abort_if($reviewer->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'confidence_level' => ['nullable', Rule::in(array_keys(Reviewer::CONFIDENCE_LABELS))],
        ]);

        $reviewer->update([
            'last_reviewed_at' => now(),
            'confidence_level' => $validated['confidence_level'] ?? $reviewer->confidence_level,
        ]);

        $reviewer->load('subject');

        return response()->json([
            'message' => 'Marked as reviewed.',
            'data' => $this->formatReviewer($reviewer),
        ]);
    }

    public function downloadAttachment(Request $request, Reviewer $reviewer): StreamedResponse
    {
        abort_if($reviewer->user_id !== $request->user()->id, 404);
        abort_if(! $reviewer->attachment_path || ! Storage::disk('local')->exists($reviewer->attachment_path), 404);

        return Storage::disk('local')->download(
            $reviewer->attachment_path,
            $reviewer->attachment_name ?: 'attachment',
            ['Content-Type' => 'application/octet-stream']
        );
    }

    public function destroy(Request $request, Reviewer $reviewer): JsonResponse
    {
        abort_if($reviewer->user_id !== $request->user()->id, 404);

        if ($reviewer->attachment_path) {
            Storage::disk('local')->delete($reviewer->attachment_path);
        }

        $reviewer->delete();

        return response()->json(['message' => 'Reviewer deleted successfully.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReviewer(Request $request): array
    {
        $userId = $request->user()->id;

        return $request->validate([
            'subject_id' => [
                'required',
                'integer',
                Rule::exists('subjects', 'id')->where('user_id', $userId),
            ],
            'title' => ['required', 'string', 'max:180'],
            'topic' => ['required', 'string', 'max:180'],
            'content' => ['nullable', 'string', 'max:20000'],
            'tags' => ['nullable'],
            'confidence_level' => ['required', Rule::in(array_keys(Reviewer::CONFIDENCE_LABELS))],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,ppt,pptx,txt,md,png,jpg,jpeg', 'extensions:pdf,doc,docx,ppt,pptx,txt,md,png,jpg,jpeg', 'max:10240'],
            'topic_ids' => ['nullable'],
        ]);
    }

    /**
     * @return array<int, int>|null
     */
    private function extractTopicIds(Request $request, SubjectTopicService $topicService, int $subjectId): ?array
    {
        if (! $request->has('topic_ids')) {
            return null;
        }

        $raw = $request->input('topic_ids');
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : array_filter(explode(',', $raw));
        }

        if (! is_array($raw)) {
            return [];
        }

        return $topicService->validateTopicIdsForSubject($request->user(), $subjectId, $raw);
    }

    /**
     * @return array<int, string>
     */
    private function normalizeTags(mixed $tags): array
    {
        if (is_string($tags)) {
            $decoded = json_decode($tags, true);
            $tags = is_array($decoded) ? $decoded : explode(',', $tags);
        }

        if (! is_array($tags)) {
            return [];
        }

        return collect($tags)
            ->map(fn ($t) => trim((string) $t))
            ->filter()
            ->unique()
            ->take(10)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatReviewer(Reviewer $r): array
    {
        return [
            'id' => $r->id,
            'subject_id' => $r->subject_id,
            'subject' => $r->subject ? [
                'id' => $r->subject->id,
                'name' => $r->subject->name,
                'code' => $r->subject->code,
                'color' => $r->subject->color,
            ] : null,
            'title' => $r->title,
            'topic' => $r->topic,
            'topics' => $r->relationLoaded('subjectTopics')
                ? $r->subjectTopics->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'is_archived' => $t->isArchived()])->values()->all()
                : [],
            'content' => $r->content,
            'tags' => $r->tags ?? [],
            'confidence_level' => $r->confidence_level,
            'confidence_label' => $r->confidenceLabel(),
            'is_weak' => $r->isWeak(),
            'has_attachment' => (bool) $r->attachment_path,
            'attachment_name' => $r->attachment_name,
            'last_reviewed_at' => $r->last_reviewed_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }
}
