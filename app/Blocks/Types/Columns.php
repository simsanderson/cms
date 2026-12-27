<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Columns extends Block
{
    public function key(): string
    {
        return 'columns';
    }

    public function label(): string
    {
        return __('Columns');
    }

    public function group(): string
    {
        return __('Layout');
    }

    public function fields(): array
    {
        return [
            $this->choice('count', __('Number of columns'), ['2' => '2', '3' => '3', '4' => '4']),
        ];
    }

    public function slots(): array
    {
        return ['col1', 'col2', 'col3', 'col4'];
    }
}
