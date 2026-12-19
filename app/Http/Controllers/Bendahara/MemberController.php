<?php

namespace App\Http\Controllers\Bendahara;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Members\StoreMemberRequest;
use App\Http\Requests\Members\UpdateMemberRequest;
use App\Http\Requests\Members\UpdateMemberStatusRequest;
use App\Models\Member;
use App\Services\MemberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __construct(private MemberService $members) {}

    public function index(Request $request): View
    {
        $modal = $request->query('modal');
        abort_unless($modal === null || $modal === 'add', 404);

        return $this->renderIndex($request, $modal);
    }

    public function show(Request $request, Member $member): View
    {
        $member->load('user');
        abort_unless($member->user->role === Role::Anggota, 404);
        $modal = $request->query('modal', 'detail');
        abort_unless(in_array($modal, ['detail', 'edit', 'delete', 'status'], true), 404);

        return $this->renderIndex($request, $modal, $member);
    }

    public function store(StoreMemberRequest $request): RedirectResponse
    {
        $this->members->create($request->user(), $request->validated());

        return redirect()->route('bendahara.anggota.index')->with('success', 'Anggota baru dan akun login berhasil dibuat.');
    }

    public function update(UpdateMemberRequest $request, Member $member): RedirectResponse
    {
        $this->members->update($request->user(), $member, $request->validated());

        return redirect()->route('bendahara.anggota.index')->with('success', 'Data anggota berhasil diperbarui.');
    }

    public function updateStatus(UpdateMemberStatusRequest $request, Member $member): RedirectResponse
    {
        $status = MemberStatus::from($request->validated('status'));
        $this->members->changeStatus($request->user(), $member, $status);

        return redirect()->route('bendahara.anggota.index')->with('success', $status === MemberStatus::Aktif
            ? 'Akun anggota berhasil diaktifkan.' : 'Akun anggota berhasil dinonaktifkan.');
    }

    public function destroy(Request $request, Member $member): RedirectResponse
    {
        try {
            $this->members->destroy($request->user(), $member);
        } catch (ValidationException $exception) {
            return redirect()->route('bendahara.anggota.show', ['member' => $member, 'modal' => 'delete'])
                ->withErrors($exception->errors());
        }

        return redirect()->route('bendahara.anggota.index')->with('success', 'Akun dan data anggota berhasil dihapus.');
    }

    private function renderIndex(Request $request, ?string $modal = null, ?Member $selected = null): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['aktif', 'nonaktif'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $q = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;

        $base = Member::query()->whereHas('user', fn ($query) => $query->where('role', Role::Anggota->value));
        $total = (clone $base)->count();
        $active = (clone $base)->active()->count();

        $query = (clone $base)->with('user');
        if ($q !== '') {
            $query->whereHas('user', fn ($user) => $user->where(function ($match) use ($q): void {
                $match->where('name', 'like', '%'.$q.'%')->orWhere('email', 'like', '%'.$q.'%');
            }));
        }
        if ($status !== null) {
            $query->where('status', $status);
        }
        $pageFilters = array_filter(['q' => $q, 'status' => $status], fn ($value) => $value !== null && $value !== '');
        $members = $query->orderBy('id')->paginate(5)->withPath(route('bendahara.anggota.index'))->appends($pageFilters);
        $returnFilters = $pageFilters;
        if ($members->currentPage() > 1) {
            $returnFilters['page'] = $members->currentPage();
        }

        return view('bendahara.members.index', [
            'members' => $members, 'total' => $total, 'active' => $active, 'inactive' => $total - $active,
            'q' => $q, 'status' => $status, 'modal' => $modal, 'selected' => $selected,
            'returnFilters' => $returnFilters,
            'hasHistory' => $selected ? $this->members->hasFinancialHistory($selected) : false,
        ]);
    }
}
