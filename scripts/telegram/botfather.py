"""Read the current token of an owned bot via BotFather's read-only menu.

Never use /token, revoke, create, delete or transfer actions. Unknown menus fail closed.
"""
import asyncio
import re

TOKEN = re.compile(r"(?<![A-Za-z0-9_:-])([1-9][0-9]{0,19}:[A-Za-z0-9_-]{20,200})(?![A-Za-z0-9_-])")
BOTFATHER_ID = 93372553


def token_for(message, bot_id):
    values = {value for value in TOKEN.findall(message or "") if value.split(":", 1)[0] == bot_id}
    return next(iter(values)) if len(values) == 1 else None


def incoming(message):
    return message is not None and not getattr(message, "out", True) and getattr(message, "sender_id", None) == BOTFATHER_ID


def button_index(message, labels, callback_type):
    matches = [
        (i, j) for i, row in enumerate(message.buttons or []) for j, button in enumerate(row)
        if isinstance(button.button, callback_type) and button.text.strip().casefold() in labels
    ]
    return matches[0] if len(matches) == 1 else None


async def wait_menu(client, peer, previous, predicate):
    # BotFather normally edits the inline menu. Some versions send a new message.
    for _ in range(12):
        edited = await client.get_messages(peer, ids=previous.id)
        if incoming(edited) and predicate(edited):
            return edited
        latest = await client.get_messages(peer, limit=1, min_id=previous.id)
        if latest and incoming(latest[0]) and predicate(latest[0]):
            return latest[0]
        await asyncio.sleep(.2)
    return None


async def read_token(client, peer, bot_id, username, callback_type):
    async with client.conversation(peer, timeout=5, exclusive=True) as conversation:
        command = await conversation.send_message("/mybots")
        menu = await conversation.get_response(command)
        if not incoming(menu):
            return None
        index = button_index(menu, {username.casefold(), "@" + username.casefold()}, callback_type)
        if index is None:
            return None
        await menu.click(*index)
        detail = await wait_menu(client, peer, menu, lambda m: button_index(m, {"api token"}, callback_type) is not None)
        if detail is None:
            return None
        index = button_index(detail, {"api token"}, callback_type)
        await detail.click(*index)
        result = await wait_menu(client, peer, detail, lambda m: token_for(m.raw_text, bot_id) is not None)
        return token_for(result.raw_text, bot_id) if result else None


async def load_tokens(client, entries, requested, callback_type):
    if not isinstance(requested, list) or not 1 <= len(requested) <= 3:
        return []
    owned = {str(bot.id): bot.username for bot in entries if getattr(bot, "bot", False) and getattr(bot, "username", None)}
    peer = await client.get_entity("BotFather")
    if (getattr(peer, "id", None) != BOTFATHER_ID or not getattr(peer, "verified", False)
            or not getattr(peer, "bot", False) or (getattr(peer, "username", "") or "").casefold() != "botfather"):
        return []
    output = []
    for bot_id in requested:
        username = owned.get(bot_id)
        if not username:
            continue
        try:
            token = await asyncio.wait_for(read_token(client, peer, bot_id, username, callback_type), timeout=5)
        except (asyncio.TimeoutError, ValueError):
            continue
        if token:
            output.append({"id": bot_id, "token": token})
    return output
