"""Offline BotFather tests with synthetic tokens, no Telegram credentials."""
import importlib.util
import pathlib
import types
import unittest
from unittest.mock import AsyncMock, patch

path = pathlib.Path(__file__).resolve().parents[2] / "scripts" / "telegram" / "botfather.py"
spec = importlib.util.spec_from_file_location("bf", path)
bf = importlib.util.module_from_spec(spec)
spec.loader.exec_module(bf)


class Callback:
    def __init__(self, label, data):
        self.text, self.data = label, data


class CallbackTimeout(Exception):
    pass


def menu(id, text="", buttons=()):
    return types.SimpleNamespace(id=id, raw_text=text, out=False, sender_id=bf.BOTFATHER_ID,
        reply_markup=types.SimpleNamespace(rows=[types.SimpleNamespace(buttons=[Callback(label, data) for label, data in buttons])]))


def request(**kwargs):
    return kwargs


class BotFatherTests(unittest.IsolatedAsyncioTestCase):
    async def test_polling_with_updates_off(self):
        token = "12345:" + "a" * 35
        initial = menu(13, buttons=[("@my_bot", b"select")])
        detail = menu(13, buttons=[("API Token", b"read"), ("Delete Bot", b"delete")])
        final = menu(13, token, [("Revoke current token", b"revoke")])

        class Client:
            send_message = AsyncMock(return_value=types.SimpleNamespace(id=12))
            get_messages = AsyncMock(side_effect=[[initial], detail, final])
            rpc = AsyncMock(side_effect=[CallbackTimeout(), None])

            async def __call__(self, value):
                return await self.rpc(value)
        client = Client()
        peer = object()
        result, issue = await bf.read_token(client, peer, "12345", "my_bot", Callback, request, CallbackTimeout)
        self.assertEqual(result, token)
        self.assertIsNone(issue)
        client.send_message.assert_awaited_once_with(peer, "/mybots")
        self.assertEqual([x.args[0]["data"] for x in client.rpc.await_args_list], [b"select", b"read"])
        self.assertEqual(client.get_messages.await_args_list[0].kwargs, {"limit": 1, "min_id": 12})
        self.assertIsNone(bf.token_for(token, "99999"))

    async def test_stale_menu_and_foreign_sender_ignored(self):
        old = menu(12, buttons=[("@my_bot", b"select")])
        foreign = menu(13, buttons=[("@my_bot", b"select")])
        foreign.sender_id = 123
        client = types.SimpleNamespace(get_messages=AsyncMock(side_effect=[[old], [foreign], []]))
        with patch.object(bf.asyncio, "sleep", AsyncMock()):
            result = await bf.wait_menu(client, object(), types.SimpleNamespace(id=12), lambda m: True, allow_edit=False)
        self.assertIsNone(result)

    async def test_unknown_bot_menu_is_not_clicked(self):
        client = types.SimpleNamespace(send_message=AsyncMock(return_value=types.SimpleNamespace(id=12)),
            get_messages=AsyncMock(return_value=[menu(13, buttons=[("Revoke current token", b"revoke")])]))
        token, issue = await bf.read_token(client, object(), "12345", "my_bot", Callback, request, CallbackTimeout)
        self.assertIsNone(token)
        self.assertEqual(issue, "tokens_bot_missing")

    async def test_unverified_botfather_is_rejected(self):
        client = types.SimpleNamespace(get_entity=AsyncMock(return_value=types.SimpleNamespace(id=bf.BOTFATHER_ID,verified=False,bot=True,username="BotFather")))
        self.assertEqual(await bf.load_tokens(client, [], ["123"], Callback, request, CallbackTimeout), ([], "tokens_peer_unverified"))
