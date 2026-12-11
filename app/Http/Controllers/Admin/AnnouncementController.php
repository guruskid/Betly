<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::query()->with('creator')->latest()->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.announcements.form', ['announcement' => new Announcement]);
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $announcement = Announcement::create($this->validated($request) + [
            'created_by' => $request->user()->id,
        ]);

        $audit->record('announcement.created', $announcement, null, $audit->snapshot($announcement), $request);

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement sent.');
    }

    public function edit(Announcement $announcement): View
    {
        return view('admin.announcements.form', ['announcement' => $announcement]);
    }

    public function update(Request $request, Announcement $announcement, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($announcement);
        $announcement->update($this->validated($request));
        $audit->record('announcement.updated', $announcement, $before, $audit->snapshot($announcement), $request);

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement updated.');
    }

    public function destroy(Request $request, Announcement $announcement, AuditService $audit): RedirectResponse
    {
        $before = $audit->snapshot($announcement);
        $audit->record('announcement.deleted', $announcement, $before, null, $request);
        $announcement->delete();

        return back()->with('success', 'Announcement deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:2000'],
            'level' => ['required', 'in:info,success,warning,error'],
            'audience' => ['required', 'in:all,free,pro'],
            'action_label' => ['nullable', 'string', 'max:80'],
            'action_url' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
