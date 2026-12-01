<?php

namespace Xsamratx\ElementFlow\Tests\Fixtures\app;

use Illuminate\Foundation\Http\FormRequest;

class SaveCvRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:100']];
    }
}
