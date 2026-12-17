<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Weekday;
use App\Support\LearnerTimezone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The learner's reminder switch, time and weekdays.
 *
 * A reminder can only be saved with a real 24-hour time and known weekdays.
 * While the switch is on, at least one day must be selected, so a stored
 * enabled reminder always has a day on which it can arrive.
 */
final class UpdateReminderPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'days' => $this->boolean('enabled')
                ? ['required', 'array', 'min:1']
                : ['present', 'array'],
            'days.*' => ['integer', 'distinct', Rule::enum(Weekday::class)],
            'timezone' => ['nullable', 'string', 'timezone'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'days.min' => 'Choose at least one day for your reminder.',
            'days.required' => 'Choose at least one day for your reminder.',
            'days.*.enum' => 'Choose a day from Monday to Sunday.',
            'time.regex' => 'Choose a valid time, like 08:00.',
            'timezone.timezone' => 'Choose a valid time zone.',
        ];
    }

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }

    public function time(): string
    {
        return (string) $this->input('time');
    }

    /**
     * @return list<Weekday>
     */
    public function days(): array
    {
        $input = $this->input('days', []);
        $days = [];

        if (is_array($input)) {
            foreach ($input as $value) {
                $weekday = Weekday::tryFrom((int) $value);

                if ($weekday instanceof Weekday) {
                    $days[$weekday->value] = $weekday;
                }
            }
        }

        ksort($days);

        return array_values($days);
    }

    public function timezone(): string
    {
        return LearnerTimezone::normalise($this->input('timezone'));
    }
}
