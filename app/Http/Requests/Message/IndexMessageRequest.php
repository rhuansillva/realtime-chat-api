<?php

namespace App\Http\Requests\Message;

use App\Services\MessageService;
use Illuminate\Foundation\Http\FormRequest;

class IndexMessageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'before' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.MessageService::MAX_PAGE_SIZE],
        ];
    }
}
