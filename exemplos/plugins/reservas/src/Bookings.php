<?php

namespace Plugin\Reservas;

use AgentPress\Plugin\Request;
use AgentPress\Plugin\Response;
use AgentPress\Plugin\Site;

final class Bookings
{
    private const MAX_NIGHTS = 30;
    private const MAX_AHEAD = 540;
    private const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function __construct(private Site $site)
    {
    }

    public function add(Request $request): Response
    {
        if ($this->site->tooMany('add', $request->ip(), 8, 600)) {
            return Response::form($request, false, 'Muitos pedidos. Tente de novo em 10 minutos.');
        }
        $roomId = $request->input('quarto');
        $room = preg_match('/^[0-9A-Z]{26}$/D', $roomId) === 1 ? $this->site->content->entry($roomId) : null;
        if ($room !== null && $room['type'] !== 'quarto') {
            $room = null;
        }
        $arrive = $this->date($request->input('chegada'));
        $depart = $this->date($request->input('saida'));
        $guests = (int) $request->input('pessoas');
        $name = mb_substr($request->input('nome'), 0, 80);
        $email = $request->input('email');
        $phone = $request->input('telefone');
        $message = mb_substr($request->input('mensagem'), 0, 1000);
        $today = $this->site->today();
        $errors = [];
        if ($room === null) {
            $errors['quarto'] = 'Escolha um quarto.';
        }
        if ($arrive === null || $arrive->format('Y-m-d') < $today) {
            $errors['chegada'] = 'Escolha uma data de chegada a partir de hoje.';
        } elseif ($arrive > (new \DateTimeImmutable($today))->modify('+' . self::MAX_AHEAD . ' days')) {
            $errors['chegada'] = 'Ainda não abrimos reservas para essa data.';
        }
        if ($depart === null || ($arrive !== null && $depart <= $arrive)) {
            $errors['saida'] = 'A saída precisa ser depois da chegada.';
        } elseif ($arrive !== null && $arrive->diff($depart)->days > self::MAX_NIGHTS) {
            $errors['saida'] = 'Para mais de 30 noites, fale com a pousada.';
        }
        $max = $room === null ? 12 : (int) ($room['fields']['hospedes'] ?? 12);
        if ($guests < 1 || $guests > $max) {
            $errors['pessoas'] = 'Este quarto recebe de 1 a ' . $max . ' pessoas.';
        }
        if ($name === '') {
            $errors['nome'] = 'Escreva seu nome.';
        }
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Este e-mail não parece certo.';
        }
        if (preg_match('/^[0-9 ()+.-]{8,30}$/D', $phone) !== 1) {
            $errors['telefone'] = 'Escreva o número com DDD.';
        }
        if ($errors !== []) {
            return Response::form($request, false, 'Confira os campos. ' . implode(' ', $errors), $errors);
        }
        $from = $arrive->format('Y-m-d');
        $to = $depart->format('Y-m-d');
        $token = bin2hex(random_bytes(24));
        $id = $this->site->db->lock('room-' . $roomId, function () use ($roomId, $from, $to, $guests, $name, $email, $phone, $message, $token): int {
            if ($this->site->db->int("SELECT COUNT(*) FROM {bookings} WHERE room_id = ? AND status <> 'cancelada' AND arrive < ? AND depart > ?", [$roomId, $to, $from]) > 0) {
                return 0;
            }

            return $this->site->db->insert('bookings', ['room_id' => $roomId, 'arrive' => $from, 'depart' => $to, 'guests' => $guests, 'name' => $name, 'email' => $email, 'phone' => $phone, 'message' => $message, 'token' => $token, 'created_at' => $this->site->now()->format('Y-m-d H:i:s')]);
        });
        if ($id === 0) {
            $taken = 'Este quarto já está reservado em parte dessas datas. Veja o calendário e escolha outras datas ou outro quarto.';

            return Response::form($request, false, $taken, ['chegada' => $taken]);
        }
        $text = "Novo pedido de reserva nº $id\n\nQuarto: {$room['title']}\nChegada: {$arrive->format('d/m/Y')}\nSaída: {$depart->format('d/m/Y')}\nPessoas: $guests\nNome: $name\nE-mail: $email\nTelefone: $phone\nMensagem: $message\n\nAs datas já estão bloqueadas no calendário. Para confirmar ou cancelar (e liberar as datas):\n" . $this->site->url('/reservas-gerir/' . $id) . '?t=' . $token;
        $subject = 'Pedido de reserva: ' . $room['title'] . ', ' . $arrive->format('d/m/Y');
        $notify = $this->site->settings->text('notify');
        $notify === '' ? $this->site->mail->owner($subject, $text, $email) : $this->site->mail->send($notify, $subject, $text, $email);
        $this->site->goals->reach('pedido');

        return Response::form($request, true, 'Recebemos seu pedido, ' . $name . '. As datas ficam guardadas para você e a pousada entra em contato para confirmar.');
    }

    public function view(Request $request, string $id): Response
    {
        $b = $this->find($id, $request->query('t'));
        if ($b === null) {
            return Response::page('Reserva não encontrada', '<p>Este endereço não vale.</p>', 404);
        }

        return $this->page($b);
    }

    public function change(Request $request, string $id): Response
    {
        $b = $this->find($id, $request->input('t'));
        if ($b === null) {
            return Response::page('Reserva não encontrada', '<p>Este endereço não vale.</p>', 404);
        }
        $action = $request->input('acao');
        if ($b['status'] !== 'cancelada' && ($action === 'confirmada' || $action === 'cancelada')) {
            $this->site->db->update('bookings', ['status' => $action], ['id' => (int) $b['id']]);
            $b['status'] = $action;
        }

        return $this->page($b);
    }

    public function calendar(array $props): array
    {
        $today = $this->site->today();
        $first = (new \DateTimeImmutable($today))->modify('first day of this month');
        $end = $first->modify('+12 months');
        $rows = $this->site->db->rows("SELECT room_id, arrive, depart FROM {bookings} WHERE status <> 'cancelada' AND depart > ? AND arrive < ?", [$first->format('Y-m-d'), $end->format('Y-m-d')]);
        $busy = [];
        foreach ($rows as $row) {
            for ($d = new \DateTimeImmutable($row['arrive']); $d->format('Y-m-d') < $row['depart']; $d = $d->modify('+1 day')) {
                $busy[$row['room_id']][$d->format('Y-m-d')] = true;
            }
        }
        $rooms = [];
        foreach ($this->site->content->find('quarto', 50) as $room) {
            $months = [];
            for ($m = $first; $m < $end; $m = $m->modify('+1 month')) {
                $days = array_fill(0, (int) $m->format('w'), ['n' => '', 'state' => 'vazio']);
                for ($n = 1; $n <= (int) $m->format('t'); $n++) {
                    $key = $m->format('Y-m-') . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
                    $state = $key < $today ? 'passado' : (isset($busy[$room['id']][$key]) ? 'ocupado' : 'livre');
                    $days[] = ['n' => $n, 'state' => $state];
                }
                while (count($days) % 7 !== 0) {
                    $days[] = ['n' => '', 'state' => 'vazio'];
                }
                $months[] = ['label' => self::MONTHS[(int) $m->format('n') - 1] . ' ' . $m->format('Y'), 'weeks' => array_chunk($days, 7)];
            }
            $rooms[] = ['id' => $room['id'], 'title' => $room['title'], 'guests' => (int) ($room['fields']['hospedes'] ?? 0), 'rate' => (int) ($room['fields']['diaria'] ?? 0), 'months' => $months];
        }

        return ['rooms' => $rooms, 'today' => $today];
    }

    public function erase(array $data): void
    {
        $this->site->db->exec("UPDATE {bookings} SET name = '', email = '', phone = '', message = '' WHERE email = ?", [$data['email']]);
    }

    public function tidy(): void
    {
        $this->site->db->exec('DELETE FROM {bookings} WHERE depart < ?', [$this->site->now()->modify('-180 days')->format('Y-m-d')]);
    }

    private function date(string $value): ?\DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $d !== false && $d->format('Y-m-d') === $value ? $d : null;
    }

    private function find(string $id, string $token): ?array
    {
        $b = $this->site->db->row('SELECT * FROM {bookings} WHERE id = ?', [(int) $id]);

        return $b !== null && hash_equals($b['token'], $token) ? $b : null;
    }

    private function page(array $b): Response
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $room = $this->site->content->entry($b['room_id']);
        $html = '<p><strong>' . $e($room['title'] ?? 'Quarto') . '</strong><br>' . $e(date('d/m/Y', strtotime($b['arrive']))) . ' a ' . $e(date('d/m/Y', strtotime($b['depart']))) . ', ' . (int) $b['guests'] . ' pessoa(s)<br>' . $e($b['name']) . ' · ' . $e($b['email']) . ' · ' . $e($b['phone']) . '</p><p>Situação: <strong>' . $e($b['status']) . '</strong></p>';
        if ($b['status'] !== 'cancelada') {
            $html .= '<form method="post" action="' . $e($this->site->path('/reservas-gerir/' . (int) $b['id'])) . '"><input type="hidden" name="t" value="' . $e($b['token']) . '">';
            if ($b['status'] === 'pendente') {
                $html .= '<button class="botao" name="acao" value="confirmada">Confirmar</button> ';
            }
            $html .= '<button class="botao" name="acao" value="cancelada">Cancelar e liberar as datas</button></form>';
        }

        return Response::page('Reserva nº ' . (int) $b['id'], $html);
    }
}
