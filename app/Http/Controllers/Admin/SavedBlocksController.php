<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\Blocks;
use App\Http\Controllers\Controller;
use App\Models\SavedBlock;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavedBlocksController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(['block', 'page'])],
            'blocks' => ['required', 'array', 'max:'.($request->input('kind') === 'block' ? 1 : Blocks::MAX)],
        ]);
        $data['blocks'] = Blocks::clean($data['blocks']);

        if ($data['blocks'] === []) {
            throw ValidationException::withMessages(['blocks' => __('There is nothing there to save.')]);
        }

        SavedBlock::create($data);
        Notice::success(__('Kept for later'));

        return back();
    }

    public function destroy(SavedBlock $saved)
    {
        $saved->delete();
        Notice::success(__('Deleted'));

        return back();
    }
}
