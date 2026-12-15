<?php
declare(strict_types=1);

require_once SI_ROOT . '/includes/ChatBot.php';

function chat_state(): array
{
    $enabled = ChatBot::enabled();
    $session = $enabled ? ChatBot::session(false) : null;
    $suggestions = array_values(array_filter(array_map('trim', explode("\n", (string) Settings::get('chat_suggestions', "Help me pick a size\nShow me leggings under ₹1,500\nWhere is my order?\nWhat is your return policy?")))));
    return [
        'enabled' => $enabled,
        'name' => (string) Settings::get('chat_name', 'Ignite Assistant'),
        'greeting' => (string) Settings::get('chat_greeting', 'Hi! I am your SHE IGNITES assistant. Ask me about sizes, products, offers or your order.'),
        'suggestions' => array_slice($suggestions, 0, 5),
        'history' => $session ? ChatBot::history((int) $session['id']) : [],
        'design' => ChatBot::design(),
        'powered_by' => ChatBot::POWERED_BY,
    ];
}

function chat_send(): array
{
    if (!ChatBot::enabled()) {
        throw new ApiError('The assistant is not available right now.', 503);
    }
    rate_limit('chat', 30, 600);
    $msg = mb_substr(str_input('message'), 0, 1200);
    if ($msg === '') {
        throw new ApiError('Type a message first.', 422);
    }
    try {
        return ChatBot::reply($msg, mb_substr(str_input('page'), 0, 190));
    } catch (Throwable $e) {
        error_log('[chat] ' . $e->getMessage());
        return ['id' => null, 'reply' => 'I am having trouble connecting right now. Please try again in a moment, or reach us through the contact page.', 'products' => []];
    }
}

function chat_clear(): array
{
    unset($_SESSION['chat_token']);
    return ['message' => 'Conversation cleared.'];
}

/** Thumbs up / down on an assistant message of the shopper's own conversation. */
function chat_feedback(): array
{
    $session = ChatBot::session(false);
    $value = (int) input('value', 0);
    if (!$session || !in_array($value, [1, -1], true)) {
        throw new ApiError('Nothing to rate.', 422);
    }
    dbq("UPDATE chat_messages SET feedback = ? WHERE id = ? AND session_id = ? AND role = 'assistant'", [$value, (int) input('id', 0), $session['id']]);
    return ['saved' => true];
}

/** Lightweight widget analytics: panel opened, suggestion used, product card clicked. */
function chat_event(): array
{
    $type = str_input('type');
    if (!in_array($type, ['open', 'product_click', 'suggestion'], true)) {
        return ['saved' => false];
    }
    rate_limit('chat_event', 60, 600);
    $session = ChatBot::session($type === 'open');
    if ($type === 'open' && $session) {
        db_update('chat_sessions', ['opened' => 1, 'page' => $session['page'] ?: (mb_substr(str_input('page'), 0, 190) ?: null)], 'id = ?', [$session['id']]);
    }
    db_insert('chat_events', ['session_id' => $session['id'] ?? null, 'type' => $type, 'ref' => mb_substr(str_input('ref'), 0, 190) ?: null, 'created_at' => now()]);
    return ['saved' => true];
}