<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(
            collect($this->all())
                ->map(fn ($value) => is_string($value)
                    ? strip_tags(trim($value))
                    : $value
                )
                ->toArray()
        );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $unit = $this->route('unit');

        if (! $unit instanceof Unit) {
            abort(404);
        }

        return [
            'project_id' => [
                'required',
                'exists:projects,id',
            ],

            'unit_number' => [
                'required',
                'string',
                'max:255',

                Rule::unique('units')
                    ->where(fn ($query) => $query->where('project_id', $this->project_id)
                    )
                    ->ignore($unit->id),
            ],

            'floor' => [
                'required',
                'integer',
                'min:1',
            ],

            'unit_type' => [
                'required',
                'in:apartment,penthouse,office_space,commercial,studio,duplex',
            ],

            'size' => [
                'required',
                'numeric',
                'min:0',
            ],

            'price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'status' => [
                'required',
                'in:available,reserved,sold',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $projectId = $this->input('project_id');
            $floor = $this->input('floor');

            if (! is_numeric($projectId) || ! is_numeric($floor)) {
                return;
            }

            $project = Project::find((int) $projectId);

            if ($project !== null && (int) $floor > $project->total_floors) {
                $validator->errors()->add(
                    'floor',
                    'The selected floor exceeds the total floors of the project.'
                );
            }
        });
    }
}
