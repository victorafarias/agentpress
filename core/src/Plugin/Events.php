<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** Avisos que o sistema dá. Chegam pela fila, depois da resposta ao visitante. */
final class Events
{
    /** form, submission_id, page, fields (nome => valor), labels (nome => rótulo) */
    public const FORM_SUBMITTED = 'form.submitted';
    /** changeset_id, title, items (lista de kind, id, handle, title, path, operation) */
    public const CHANGESET_PUBLISHED = 'changeset.published';
    /** member_id, name, email */
    public const MEMBER_CONFIRMED = 'member.confirmed';

    /** email. Alguém pediu a exclusão dos próprios dados: apague ou anonimize o que o plugin guarda com este endereço. */
    public const PERSON_ERASED = 'person.erased';

    public const ALL = [self::FORM_SUBMITTED, self::CHANGESET_PUBLISHED, self::MEMBER_CONFIRMED, self::PERSON_ERASED];
}
