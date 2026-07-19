<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Architecture tests (TEST_PLAN.md §3.1)
|--------------------------------------------------------------------------
|
| These protect the three structural invariants of the codebase. They must
| never be weakened (CLAUDE.md, TEST_PLAN.md §3.3).
|
*/

// TC-ARC-01 — the Anthropic SDK may only be touched behind the ClaudeGateway
// seam. Nothing outside App\Ai may reference the Anthropic\ namespace
// (SPECIFICATION.md §4.1, invariant #3).
arch('the Anthropic SDK is only used inside App\\Ai (TC-ARC-01)')
    ->expect('Anthropic')
    ->toOnlyBeUsedIn('App\Ai');

// TC-ARC-02 — every application file declares strict types.
arch('application code declares strict_types (TC-ARC-02)')
    ->expect('App')
    ->toUseStrictTypes();

// TC-ARC-03 — no debug helpers survive into committed code.
arch('no debug helpers are used (TC-ARC-03)')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'var_export', 'print_r'])
    ->not->toBeUsed();
