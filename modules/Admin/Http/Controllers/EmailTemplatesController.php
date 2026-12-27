<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Notifications\Models\EmailTemplate;
use Modules\Notifications\Services\EmailTemplates;
use Modules\Notifications\Support\NotificationTypes;
use Modules\Platform\Services\Audit;

/** Wording of the e-mails that the site sends, one text for each type of notification. */
class EmailTemplatesController
{
    public function __construct(private EmailTemplates $templates, private Audit $audit) {}

    public function index(): Response
    {
        $changed = EmailTemplate::query()->get()->keyBy('type');

        return Inertia::render('Admin/Emails/Index', [
            'groups' => collect($this->types())->map(fn (array $t, string $type) => [
                'type' => $type, 'label' => $t['label'], 'group' => $t['group'],
                'changed' => $changed->get($type)?->updated_at?->isoFormat('D MMMM YYYY'),
            ])->groupBy('group'),
        ]);
    }

    public function edit(string $type): Response
    {
        $saved = EmailTemplate::query()->where('type', $type)->first();

        return Inertia::render('Admin/Emails/Edit', [
            'type' => $type,
            'label' => $this->types()[$type]['label'],
            'required' => $this->types()[$type]['required'],
            'template' => ['subject' => $saved->subject ?? EmailTemplates::SUBJECT, 'body' => $saved->body ?? EmailTemplates::BODY],
            'changed' => $saved !== null,
            'placeholders' => array_map(fn (array $p) => $p[0].($p[1] ? '' : '. Not for the subject'), EmailTemplates::PLACEHOLDERS),
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        EmailTemplate::query()->updateOrCreate(['type' => $type], [...$this->text($request), 'updated_by' => $request->user()?->getAuthIdentifier()]);
        $this->audit->record('email_template.updated', null, ['type' => $type]);

        return back()->with('success', 'Saved. The next e-mail of this type uses the new text.');
    }

    public function reset(string $type): RedirectResponse
    {
        if (EmailTemplate::query()->where('type', $type)->delete()) {
            $this->audit->record('email_template.reset', null, ['type' => $type]);
        }

        return back()->with('success', 'The built-in text is used again.');
    }

    public function preview(Request $request, string $type): JsonResponse
    {
        $mail = $this->templates->compose($type, 'Example heading', [
            'This is where the message appears. Its words depend on what happened.',
            'Some messages have more than one paragraph.',
        ], (string) $request->user()?->getAttribute('name'), $this->text($request))->action('Example button', url('/app'));

        return response()->json(['subject' => $mail->subject, 'html' => (string) $mail->render()]);
    }

    /** @return array{subject: string, body: string} */
    private function text(Request $request): array
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:5000']]);
        $text = ['subject' => trim($data['subject']), 'body' => trim(str_replace("\r\n", "\n", $data['body']))];
        if ($problems = $this->templates->problems($text['subject'], $text['body'])) {
            throw ValidationException::withMessages($problems);
        }

        return $text;
    }

    /** @return array<string, array{label: string, group: string, mail: bool, in_app: bool, required: bool, staff?: bool, outside?: bool}> */
    public static function types(): array
    {
        return array_filter(NotificationTypes::TYPES, fn (array $t) => $t['mail']);
    }
}
