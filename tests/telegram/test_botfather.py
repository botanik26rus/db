"""Offline BotFather menu checks with synthetic tokens, never Telegram credentials."""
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
    pass


def menu(text="", buttons=()):
    return types.SimpleNamespace(id=12, raw_text=text, out=False, sender_id=bf.BOTFATHER_ID,
        buttons=[[types.SimpleNamespace(text=label, button=Callback()) for label in buttons]], click=AsyncMock())


class BotFatherTests(unittest.IsolatedAsyncioTestCase):
    async def test_only_read_buttons_and_matching_id(self):
        token = "12345:" + "a" * 35
        initial = menu(buttons=["@my_bot"])
        detail = menu(buttons=["API Token", "Delete Bot"])
        final = menu(token, ["Revoke current token"])
        conv = types.SimpleNamespace(send_message=AsyncMock(return_value=object()), get_response=AsyncMock(return_value=initial))
        class Context:
            async def __aenter__(self): return conv
            async def __aexit__(self, *_): pass
        client = types.SimpleNamespace(conversation=lambda *a, **k: Context())
        with patch.object(bf,"wait_menu",AsyncMock(side_effect=[detail,final])):
            result = await bf.read_token(client, object(), "12345", "my_bot", Callback)
        self.assertEqual(result,token)
        conv.send_message.assert_awaited_once_with("/mybots")
        initial.click.assert_awaited_once_with(0,0)
        detail.click.assert_awaited_once_with(0,0)
        final.click.assert_not_awaited()
        self.assertIsNone(bf.token_for(token,"99999"))

    async def test_unverified_botfather_is_rejected(self):
        client = types.SimpleNamespace(get_entity=AsyncMock(return_value=types.SimpleNamespace(id=bf.BOTFATHER_ID,verified=False,bot=True,username="BotFather")))
        self.assertEqual(await bf.load_tokens(client,[] ,["123"],Callback),[])
