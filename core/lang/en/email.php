<?php

declare(strict_types=1);

return [
    'mail.password_reset.subject' => 'Create a new password for {site}',
    'mail.password_reset.body' => 'We received a request to change your panel password for {site}.' . "\n" . '' . "\n" . 'The link lasts one hour and works once. If it was not you, ignore this message: nothing changes.',
    'mail.password_reset.link' => 'Create a new password',
    'mail.password_changed.subject' => 'Your password for {site} was changed',
    'mail.password_changed.body' => 'The panel password for {site} was just changed and other sessions were closed.' . "\n" . '' . "\n" . 'If it was not you, recover access now.',
    'mail.password_changed.link' => 'Recover access',
    'mail.new_login.subject' => 'New sign-in to the {site} panel',
    'mail.new_login.body' => 'Someone signed in to the {site} panel with your account from a new browser.' . "\n" . '' . "\n" . 'Browser: {agent}' . "\n" . 'When: {when}' . "\n" . '' . "\n" . 'If it was you, there is nothing to do. If not, close the sessions and change your password.',
    'mail.new_login.link' => 'Close sessions',
    'mail.invite.subject' => 'Invitation to follow {site}',
    'mail.invite.body' => 'Hello, {name}.' . "\n" . '' . "\n" . 'You were invited to follow {site} in the AgentPress panel. Create your password with the link, which lasts 7 days.',
    'mail.invite.link' => 'Create password',
    'mail.agent_new.subject' => 'New agent connected to {site}',
    'mail.agent_new.body' => '{who} created access for the agent “{agent}”. If you do not recognize it, revoke it now.',
    'mail.agent_new.link' => 'View or revoke',
    'mail.agent_code.subject' => 'Code permission granted on {site}',
    'mail.agent_code.body' => '{who} granted code permission to the agent “{agent}”. Whoever uses this access controls the server. If this was not expected, revoke it now and change your password.',
    'mail.agent_code.link' => 'View or revoke',
    'mail.schedule_failed.subject' => 'Scheduled publication did not happen on {site}',
    'mail.schedule_failed.body' => "\"{title}\" was scheduled but was not published: {cause}\n\nAsk the agent to review the changeset and publish again.",
    'mail.schedule_failed.link' => 'See the changeset',
];
