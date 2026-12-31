"""Offline checks for the TLS WebSocket stream and DC selection."""
import importlib.util
import pathlib
import sys
import types
import unittest
from unittest.mock import AsyncMock, patch

path = pathlib.Path(__file__).resolve().parents[2] / "scripts" / "telegram" / "wss.py"
spec = importlib.util.spec_from_file_location("telegram_wss", path)
wss = importlib.util.module_from_spec(spec)
spec.loader.exec_module(wss)


class WebSocketTests(unittest.IsolatedAsyncioTestCase):
    def test_endpoint_only_overrides_dc2_and_dc4(self):
        for dc in range(1, 6):
            host, address = wss.endpoint(dc, "149.154.167.220")
            self.assertEqual(host, f"kws{dc}.web.telegram.org")
            self.assertEqual(address, "149.154.167.220" if dc in (2, 4) else host)
        with self.assertRaises(ValueError):
            wss.endpoint(2, "https://example.test")
        with self.assertRaises(ConnectionError):
            wss.endpoint(0)

    async def test_binary_stream_preserves_bytes_and_frame_boundaries(self):
        socket = types.SimpleNamespace(
            recv=AsyncMock(side_effect=[b"ab", b"cdef"]),
            send=AsyncMock(), close=AsyncMock(), wait_closed=AsyncMock(),
        )
        stream = wss.WebSocketStream(socket)
        self.assertEqual(await stream.readexactly(3), b"abc")
        self.assertEqual(await stream.readexactly(3), b"def")
        stream.write(b"header")
        stream.write(b"packet")
        await stream.drain()
        self.assertEqual([x.args[0] for x in socket.send.await_args_list], [b"header", b"packet"])
        stream.close()
        await stream.wait_closed()
        socket.close.assert_awaited_once()

    async def test_text_frame_is_rejected(self):
        stream = wss.WebSocketStream(types.SimpleNamespace(recv=AsyncMock(return_value="text")))
        with self.assertRaises(ConnectionError):
            await stream.readexactly(1)

    async def test_connection_keeps_tls_hostname_with_ip_override(self):
        # Exercise the adapter contract without Telegram credentials or network.
        class Base:
            _dc_id = 2
            def packet_codec(self, connection):
                return object()
            def _init_conn(self):
                self._writer.write(b"header")
        fake = types.ModuleType("telethon.network.connection.tcpobfuscated")
        fake.ConnectionTcpObfuscated = Base
        socket = types.SimpleNamespace(subprotocol="binary", send=AsyncMock(), close=AsyncMock())
        with patch.dict(sys.modules, {fake.__name__: fake}), patch.object(wss, "connect", AsyncMock(return_value=socket)) as connect:
            conn = wss.connection_class("149.154.167.220")()
            await conn._connect(timeout=3)
            args, kw = connect.await_args
            self.assertEqual(args, ("wss://kws2.web.telegram.org/apiws",))
            self.assertEqual(kw["host"], "149.154.167.220")
            self.assertEqual(kw["server_hostname"], "kws2.web.telegram.org")
            self.assertTrue(kw["ssl"].check_hostname)
            self.assertEqual(kw["subprotocols"], ["binary"])
            self.assertIsNone(kw["proxy"])
            socket.send.assert_awaited_once_with(b"header")


if __name__ == "__main__":
    unittest.main()
