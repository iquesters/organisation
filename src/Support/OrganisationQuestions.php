<?php

namespace Iquesters\Organisation\Support;

use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\Organisation\Models\Organisation;

/**
 * Questions other modules ask about an organisation, on its own forms, without this
 * module knowing them (e.g. community's "What kind of community is it?"). They show on:
 *
 *  - Start hosting (/start), when "A community" is chosen;
 *  - the profile form (the organisation's admins), unless the page is one person's;
 *  - the organisation form (super-admins).
 *
 * In a module's service provider (only when this module is installed):
 *
 *     app(OrganisationQuestions::class)->add('community_category', [
 *         'field' => fn () => ['label' => 'What kind of community is it?', 'type' => 'select', 'options' => [...]],
 *         'rules' => fn () => ['string', Rule::in([...])],          // "required" / "nullable" are added here
 *         'value' => fn (Organisation $o) => ...,                    // its answer now, or null
 *         'save' => fn (Organisation $o, mixed $value, ?int $by) => ..., // called only with an answer
 *         'required_on_start' => true,                               // a community must answer it on /start
 *     ], 10);
 *
 * The forms are form schemas in the database: organisation:seed rebuilds them, and a
 * module that adds a question rebuilds them in its own seed (self::syncForms()).
 */
class OrganisationQuestions
{
    use Loggable;

    public const START = 'start';

    public const PROFILE = 'profile';

    public const DETAILS = 'details';

    /** @var array<string, array{order: int, field: callable, rules: callable, value: callable, save: callable, required_on_start?: bool}> */
    private array $questions = [];

    public function add(string $id, array $question, int $order = 50): void
    {
        foreach (['field', 'rules', 'value', 'save'] as $part) {
            if (! is_callable($question[$part] ?? null)) {
                throw new \InvalidArgumentException("Organisation question {$id}: '{$part}' must be callable.");
            }
        }
        $this->questions[$id] = ['order' => $order] + $question;
    }

    /** @return array<string, array> the questions, in order */
    public function all(): array
    {
        $questions = $this->questions;
        uasort($questions, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $questions;
    }

    /**
     * The form engine's fields for one of the forms. On Start hosting they show
     * when "A community" is chosen; on the profile, unless the page is one person's
     * (the record's is_community, see self::isCommunity()).
     */
    public function fields(string $form): array
    {
        $fields = [];
        foreach ($this->all() as $id => $question) {
            $field = ['id' => $id] + (array) ($question['field'])();
            unset($field['required']);
            if ($form === self::START) {
                $field['showWhen'] = ['field' => 'host_type', 'equals' => 'community'];
                // Hidden (just me): the form engine doesn't ask for it.
                if (! empty($question['required_on_start'])) {
                    $field['required'] = true;
                }
            } elseif ($form === self::PROFILE) {
                $field['showWhen'] = ['field' => 'is_community', 'equals' => true];
            }
            $fields[] = $field;
        }

        return $fields;
    }

    /** Validation rules: [id => rules]. $start: Start hosting for a community (its required questions must be answered). */
    public function rules(bool $start = false): array
    {
        $rules = [];
        foreach ($this->all() as $id => $question) {
            $required = $start && ! empty($question['required_on_start']);
            $rules[$id] = [$required ? 'required' : 'nullable', ...(array) ($question['rules'])()];
        }

        return $rules;
    }

    /** [id => label], for validation messages. */
    public function attributes(): array
    {
        $labels = [];
        foreach ($this->all() as $id => $question) {
            $labels[$id] = (string) ((($question['field'])()['label'] ?? null) ?: $id);
        }

        return $labels;
    }

    /** The organisation's answers now: [id => value], and is_community for the profile form. */
    public function values(Organisation $organisation): array
    {
        $values = ['is_community' => self::isCommunity($organisation)];
        foreach ($this->all() as $id => $question) {
            $values[$id] = ($question['value'])($organisation);
        }

        return $values;
    }

    /** Saves the answers given; an empty answer keeps the one there is. */
    public function save(Organisation $organisation, array $input, ?int $by = null): void
    {
        foreach ($this->all() as $id => $question) {
            $value = $input[$id] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            ($question['save'])($organisation, $value, $by);
            static::logInfo('Organisation question answered', ['organisation' => $organisation->uid, 'question' => $id, 'user_id' => $by]);
        }
    }

    /** A community's page (or, as before Start hosting, no host type), not one person's. */
    public static function isCommunity(Organisation $organisation): bool
    {
        return $organisation->getMetaValue('host_type') !== 'personal';
    }

    /** Rebuild the forms that carry the questions (a module calls it in its seed after adding one). */
    public static function syncForms(): void
    {
        OrganisationForms::syncAll();
        OrganisationProfile::syncForm();
    }
}
