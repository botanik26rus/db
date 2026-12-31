"""Read current tokens only through the verified BotFather's read-only menu."""
import asyncio
import re

TOKEN = re.compile(r"(?<![A-Za-z0-9_:-])([1-9][0-9]{0,19}:[A-Za-z0-9_-]{20,200})(?![A-Za-z0-9_-])")
BOTFATHER_ID = 93372553


def token_for(message, bot_id):
    values = {value for value in TOKEN.findall(message or "") if value.split(":", 1)[0] == bot_id}
    return next(iter(values)) if len(values) == 1 else None


def incoming(message):
    return message is not None and not getattr(message, "out", True) and getattr(message, "sender_id", None) == BOTFATHER_ID


def button_for(message, labels, callback_type):
    # Raw inline markup: no lazy entity resolution or URL/button side effects.
    markup = getattr(message, "reply_markup", None)
    matches = [
        button for row in getattr(markup, "rows", []) for button in row.buttons
        if isinstance(button, callback_type) and button.text.strip().casefold() in labels
    ]
    return matches[0] if len(matches) == 1 else None


async def wait_menu(client, peer, previous, predicate, *, allow_edit=True):
    # receive_updates=False means Conversation.get_response() never sees updates.
    # Only read the current message or a newer response in the verified bot chat.
    for attempt in range(3):
        if allow_edit:
            edited = await client.get_messages(peer, ids=previous.id)
            if incoming(edited) and edited.id == previous.id and predicate(edited):
                return edited
        latest = await client.get_messages(peer, limit=1, min_id=previous.id)
        if latest and incoming(latest[0]) and latest[0].id > previous.id and predicate(latest[0]):
            return latest[0]
        if attempt < 2:
            await asyncio.sleep(.5)
    return None


async def click(client, peer, message, button, callback_request, callback_timeout):
    try:
        # Only a single matching callback, never /token, revoke, URL or destructive buttons.
        await client(callback_request(peer=peer, msg_id=message.id, data=button.data))
    except callback_timeout:
        # The bot could already have edited its message. Do not retry the click.
        pass


async def read_token(client, peer, bot_id, username, callback_type, callback_request, callback_timeout):
    command = await client.send_message(peer, "/mybots")
    labels = {username.casefold(), "@" + username.casefold()}
    menu = await wait_menu(client, peer, command, lambda m: bool(getattr(m, "reply_markup", None)), allow_edit=False)
    if menu is None:
        return None, "tokens_menu_timeout"
    button = button_for(menu, labels, callback_type)
    if button is None:
        return None, "tokens_bot_missing"
    await click(client, peer, menu, button, callback_request, callback_timeout)
    detail = await wait_menu(client, peer, menu, lambda m: button_for(m, {"api token"}, callback_type) is not None)
    if detail is None:
        return None, "tokens_detail_missing"
    button = button_for(detail, {"api token"}, callback_type)
    await click(client, peer, detail, button, callback_request, callback_timeout)
    result = await wait_menu(client, peer, detail, lambda m: token_for(m.raw_text, bot_id) is not None)
    if result is None:
        return None, "tokens_value_missing"
    return token_for(result.raw_text, bot_id), None


async def load_tokens(client, entries, requested, callback_type, callback_request, callback_timeout):
    if not isinstance(requested, list) or not 1 <= len(requested) <= 3:
        return [], "tokens_response_invalid"
    owned = {str(bot.id): bot.username for bot in entries if getattr(bot, "bot", False) and getattr(bot, "username", None)}
    try:
        peer = await client.get_entity("BotFather")
    except (ValueError, OSError):
        return [], "tokens_peer_error"
    if (getattr(peer, "id", None) != BOTFATHER_ID or not getattr(peer, "verified", False)
            or not getattr(peer, "bot", False) or (getattr(peer, "username", "") or "").casefold() != "botfather"):
        return [], "tokens_peer_unverified"
    output = []
    first_issue = None
    deadline = asyncio.get_running_loop().time() + 16
    for bot_id in requested:
        username = owned.get(bot_id)
        if not username:
            first_issue = first_issue or "tokens_not_owned"
            continue
        remaining = deadline - asyncio.get_running_loop().time()
        if remaining <= 0:
            first_issue = first_issue or "tokens_menu_timeout"
            break
        try:
            token, issue = await asyncio.wait_for(
                read_token(client, peer, bot_id, username, callback_type, callback_request, callback_timeout),
                timeout=min(remaining, 8),
            )
        except asyncio.TimeoutError:
            first_issue = first_issue or "tokens_menu_timeout"
            # Do not send further commands after a timed-out dialog operation.
            break
        except ValueError:
            first_issue = first_issue or "tokens_menu_error"
            break
        if token:
            output.append({"id": bot_id, "token": token})
        if issue:
            first_issue = first_issue or issue
    return output, first_issue
