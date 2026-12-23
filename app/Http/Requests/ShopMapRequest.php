<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The drawing of the shop, sent whole as JSON in the "map" field.
 */
class ShopMapRequest extends FormRequest
{
    /** Cells across and down an area. */
    public const GRID = 40;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // The route already asks for draw-shop.
    }

    /**
     * Read the drawing, and tidy its names: B and b are the same letter.
     */
    protected function prepareForValidation(): void
    {
        $areas = json_decode((string) $this->input('map'), true);

        $this->merge(['areas' => is_array($areas) ? array_map(fn ($area) => is_array($area) ? [
            'id' => $area['id'] ?? null,
            'name' => preg_replace('/\s+/u', ' ', trim((string) ($area['name'] ?? ''))),
            'strips' => array_map(fn ($strip) => is_array($strip) ? [
                'id' => $strip['id'] ?? null,
                'prefix' => mb_strtoupper((string) preg_replace('/\s+/u', '', (string) ($strip['prefix'] ?? ''))),
                'sockets' => $strip['sockets'] ?? null,
            ] : [], array_values((array) ($area['strips'] ?? []))),
        ] : [], array_values($areas)) : null]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $cell = ['required', 'integer', 'min:0', 'max:'.(self::GRID - 1)];

        return [
            'areas' => ['present', 'array', 'max:12'],
            'areas.*.id' => ['nullable', 'integer', 'distinct', 'exists:areas,id'],
            'areas.*.name' => ['required', 'string', 'max:40', 'distinct'],
            'areas.*.strips' => ['present', 'array', 'max:40'],
            'areas.*.strips.*.id' => ['nullable', 'integer', 'distinct', 'exists:strips,id'],
            // A digit in it would make labels clash: strip "B1" socket 2, and strip "B" socket 12.
            'areas.*.strips.*.prefix' => ['present', 'nullable', 'string', 'max:3', 'regex:/^\p{L}*$/u'],
            'areas.*.strips.*.sockets' => ['required', 'array', 'min:1', 'max:60'],
            'areas.*.strips.*.sockets.*.number' => ['required', 'integer', 'min:1', 'max:999'],
            'areas.*.strips.*.sockets.*.col' => $cell,
            'areas.*.strips.*.sockets.*.row' => $cell,
        ];
    }

    /**
     * Every socket has a name and a cell of its own.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $labels = [];

                foreach ($this->input('areas') as $area) {
                    $cells = [];

                    foreach ($area['strips'] as $strip) {
                        foreach ($strip['sockets'] as $socket) {
                            $label = $strip['prefix'].$socket['number'];
                            $cell = $socket['col'].','.$socket['row'];

                            if (isset($labels[$label])) {
                                $validator->errors()->add('map', "الإبريز {$label} مكرر. أعطِ كل مشترك حرفاً مختلفاً.");

                                return;
                            }

                            if (isset($cells[$cell])) {
                                $validator->errors()->add('map', "الإبريزان {$cells[$cell]} و{$label} في المكان نفسه.");

                                return;
                            }

                            $labels[$label] = true;
                            $cells[$cell] = $label;
                        }
                    }
                }
            },
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'areas.*.name.required' => 'اكتب اسم كل مكان، مثل: الطابق الأول.',
            'areas.*.name.distinct' => 'يوجد مكانان بالاسم نفسه.',
            'areas.*.name.max' => 'اسم المكان طويل، اختصره إلى 40 حرفاً.',
            'areas.*.strips.*.prefix.*' => 'رمز المشترك من حرف إلى ثلاثة أحرف، بدون أرقام.',
            '*' => 'تعذّر حفظ الرسم. حدّث الصفحة وأعد المحاولة.',
        ];
    }

    /**
     * @return list<array{id: int|null, name: string, strips: list<array{id: int|null, prefix: string, sockets: list<array{number: int, col: int, row: int}>}>}>
     */
    public function areas(): array
    {
        return array_map(fn (array $area) => [
            'id' => $area['id'],
            'name' => $area['name'],
            'strips' => array_map(fn (array $strip) => [
                'id' => $strip['id'],
                'prefix' => (string) $strip['prefix'],
                'sockets' => array_map(fn (array $socket) => array_map(intval(...), $socket), array_values($strip['sockets'])),
            ], $area['strips']),
        ], $this->validated('areas'));
    }
}
