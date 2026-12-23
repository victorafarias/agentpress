<?php

declare(strict_types=1);

return [
    'mail.password_reset.subject' => 'Criar nova senha em {site}',
    'mail.password_reset.body' => 'Recebemos um pedido para trocar sua senha do painel de {site}.' . "\n" . '' . "\n" . 'O link vale por uma hora e só funciona uma vez. Se não foi você, ignore esta mensagem: nada muda.',
    'mail.password_reset.link' => 'Criar nova senha',
    'mail.password_changed.subject' => 'Sua senha em {site} foi trocada',
    'mail.password_changed.body' => 'A senha do painel de {site} acabou de ser trocada e as outras sessões foram encerradas.' . "\n" . '' . "\n" . 'Se não foi você, recupere o acesso agora.',
    'mail.password_changed.link' => 'Recuperar acesso',
    'mail.new_login.subject' => 'Novo acesso ao painel de {site}',
    'mail.new_login.body' => 'Alguém entrou no painel de {site} com a sua conta em um navegador novo.' . "\n" . '' . "\n" . 'Navegador: {agent}' . "\n" . 'Quando: {when}' . "\n" . '' . "\n" . 'Se foi você, não precisa fazer nada. Se não foi, encerre as sessões e troque a senha.',
    'mail.new_login.link' => 'Encerrar sessões',
    'mail.invite.subject' => 'Convite para acompanhar {site}',
    'mail.invite.body' => 'Olá, {name}.' . "\n" . '' . "\n" . 'Você foi convidado para acompanhar {site} no painel do AgentPress. Crie sua senha pelo link, que vale por 7 dias.',
    'mail.invite.link' => 'Criar senha',
    'mail.agent_new.subject' => 'Novo agente conectado a {site}',
    'mail.agent_new.body' => '{who} criou um acesso para o agente “{agent}”. Se não reconhece, revogue agora.',
    'mail.agent_new.link' => 'Ver ou revogar',
    'mail.agent_code.subject' => 'Permissão de código concedida em {site}',
    'mail.agent_code.body' => '{who} liberou código para o agente “{agent}”. Quem usa esse acesso controla o servidor. Se não foi você, revogue agora e troque sua senha.',
    'mail.agent_code.link' => 'Ver ou revogar',
    'mail.schedule_failed.subject' => 'Publicação agendada não aconteceu em {site}',
    'mail.schedule_failed.body' => "“{title}” estava agendado, mas não foi publicado: {cause}\n\nPeça ao agente para revisar o pacote e publicar de novo.",
    'mail.schedule_failed.link' => 'Ver o pacote',
];
