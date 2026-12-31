"""Offline behavior checks: no Telegram connection and no production credentials."""
import importlib.util
import pathlib
import sys
import types
import unittest
from unittest.mock import patch

path = pathlib.Path(__file__).resolve().parents[2] / "scripts" / "telegram" / "mtproto.py"
spec = importlib.util.spec_from_file_location("bridge", path)
bridge = importlib.util.module_from_spec(spec)
spec.loader.exec_module(bridge)


class Session:
    def __init__(self, value):
        self.value = value

    def save(self):
        return "fake_session"


class Channel:
    def __init__(self, id, title, *, megagroup=False, creator=False, admin_rights=None):
        self.id, self.title = id, title
        self.megagroup, self.creator, self.admin_rights = megagroup, creator, admin_rights


class Chat:
    id, title = 88, "Group"


class GetAdminedBotsRequest:
    pass


class FakeClient:
    requests = []
    me = types.SimpleNamespace(id=12, bot=False, phone="79000000011", username="me")

    def __init__(self, *_args, **_kwargs):
        self.session = _args[0]

    async def connect(self): pass
    async def disconnect(self): pass
    async def is_user_authorized(self): return True
    async def get_me(self): return self.me
    async def send_code_request(self, phone): return types.SimpleNamespace(phone_code_hash="fake_hash")
    async def log_out(self): return True

    async def __call__(self, request):
        self.requests.append(request)
        return [types.SimpleNamespace(id=77, first_name="Bot", username="test_bot", bot=True)]

    async def iter_dialogs(self, **kwargs):
        for entity in [Channel(42, "My channel", creator=True), Channel(43, "Admin group", megagroup=True, admin_rights=True), Chat(), types.SimpleNamespace(id=99, title="Personal")]:
            yield types.SimpleNamespace(entity=entity, message="private message must not be returned")


class BridgeTests(unittest.IsolatedAsyncioTestCase):
    def setUp(self):
        FakeClient.requests = []
        FakeClient.me = types.SimpleNamespace(id=12, bot=False, phone="79000000011", username="me")
        telethon = types.ModuleType("telethon")
        telethon.TelegramClient = FakeClient
        telethon.errors = types.SimpleNamespace()
        telethon.functions = types.SimpleNamespace(bots=types.SimpleNamespace(GetAdminedBotsRequest=GetAdminedBotsRequest))
        telethon.types = types.SimpleNamespace(Channel=Channel, Chat=Chat)
        sessions = types.ModuleType("telethon.sessions")
        sessions.StringSession = Session
        self.patch = patch.dict(sys.modules, {"telethon": telethon, "telethon.sessions": sessions})
        self.patch.start()
        self.addCleanup(self.patch.stop)
        self.data = {"api_id": "123", "api_hash": "fake_hash", "phone": "+79000000011", "session": "old", "expected_id": "12"}

    async def test_send_code_returns_challenge(self):
        result = await bridge.run(dict(self.data, operation="send_code"))
        self.assertEqual(result["status"], "code_required")
        self.assertEqual(result["code_hash"], "fake_hash")

    async def test_bots_only_reads_owned_list(self):
        result = await bridge.run(dict(self.data, operation="bots"))
        self.assertEqual(result["bots"], [{"id": "77", "name": "Bot", "username": "test_bot"}])
        self.assertEqual(len(FakeClient.requests), 1)
        self.assertIsInstance(FakeClient.requests[0], GetAdminedBotsRequest)

    async def test_communities_omit_private_dialogs_and_messages(self):
        result = await bridge.run(dict(self.data, operation="communities"))
        self.assertEqual([x["role"] for x in result["communities"]], ["owner", "admin", "member"])
        self.assertEqual([x["kind"] for x in result["communities"]], ["channel", "group", "group"])
        self.assertNotIn("private message", str(result))
        self.assertNotIn("Personal", str(result))

    async def test_identity_mismatch_never_imports(self):
        FakeClient.me = types.SimpleNamespace(id=12, bot=False, phone="79000000012", username="other")
        self.assertEqual(await bridge.run(dict(self.data, operation="bots")), {"status": "identity_mismatch"})
        self.assertEqual(FakeClient.requests, [])


if __name__ == "__main__":
    unittest.main()
