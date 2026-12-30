<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use EmailValidationOrg\ContaoBundle\Guard;
use EmailValidationOrg\ContaoBundle\Policy;

/**
 * A member's address in the front end modules "Registration" and "Personal data": Contao calls a field's save callback
 * after the field's own rules (its shape, that no other member has it), and shows an exception's message at the field.
 * The back end is left alone: an editor who saves a member is not checked.
 */
#[AsCallback(table: 'tl_member', target: 'fields.email.save')]
final class MemberEmailListener
{
    public function __construct(private Guard $guard)
    {
    }

    /** @param mixed $member the member who changes the address (Contao\FrontendUser), null for a new one */
    public function __invoke(#[\SensitiveParameter] mixed $value, mixed $member = null): mixed
    {
        if ($member instanceof DataContainer || !is_string($value)) {
            return $value;
        }
        $current = is_object($member) ? $member->email : null;
        if (is_string($current) && Policy::fold(trim($current)) === Policy::fold(trim($value))) {
            // the same address again: not checked
            return $value;
        }
        $refusal = $this->guard->refusal($value, 'members');
        if ($refusal !== null) {
            throw new \RuntimeException($refusal);
        }
        return $value;
    }
}
