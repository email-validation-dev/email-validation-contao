<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\Form;
use EmailValidationOrg\ContaoBundle\Guard;

/**
 * Contao's form generator: every text field whose input validation is "E-mail address". The hook `prepareFormData`
 * runs once every field of the form, a captcha too, has passed and before anything is sent or stored, and an error
 * added there stops the form. Asked after the other listeners (low priority): a form one of them refuses costs nothing.
 */
#[AsHook('prepareFormData', priority: -256)]
final class FormListener
{
    public function __construct(private Guard $guard)
    {
    }

    /**
     * @param array<string, mixed> $submitted
     * @param array<string, string> $labels
     * @param array<object> $fields the form's fields (Contao\FormFieldModel)
     */
    public function __invoke(#[\SensitiveParameter] array $submitted, array $labels, array $fields, Form $form): void
    {
        if ($form->hasErrors()) {
            return;
        }
        foreach ($fields as $field) {
            $email = $submitted[$field->name] ?? null;
            if ($field->type !== 'text' || $field->rgxp !== 'email' || !is_string($email)) {
                continue;
            }
            $refusal = $this->guard->refusal($email, 'forms');
            if ($refusal !== null) {
                $form->addError($refusal);
                return;
            }
        }
    }
}
