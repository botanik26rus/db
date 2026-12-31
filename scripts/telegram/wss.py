"""TLS WebSocket stream adapter for Telethon's obfuscated MTProto transport."""
import asyncio
import ipaddress
import ssl as tls

from websockets.asyncio.client import connect
from websockets.exceptions import WebSocketException


def endpoint(dc_id, override=None):
    if dc_id not in range(1, 6):
        raise ConnectionError("Unsupported Telegram data center")
    host = f"kws{dc_id}.web.telegram.org"
    # The verified alternate front-end only serves DC2 and DC4.
    address = str(ipaddress.ip_address(override)) if override and dc_id in (2, 4) else host
    return host, address


class WebSocketStream:
    """Expose the stream methods used by Telethon's obfuscated connection."""

    def __init__(self, socket):
        self.socket = socket
        self.incoming = bytearray()
        self.outgoing = []
        self.closing = None

    async def readexactly(self, count):
        while len(self.incoming) < count:
            try:
                frame = await self.socket.recv()
            except WebSocketException as exc:
                raise ConnectionError("Telegram WebSocket closed") from exc
            if not isinstance(frame, bytes):
                raise ConnectionError("Telegram WebSocket returned non-binary data")
            self.incoming.extend(frame)
        result = bytes(self.incoming[:count])
        del self.incoming[:count]
        return result

    def write(self, data):
        if self.is_closing():
            raise ConnectionError("Telegram WebSocket closed")
        self.outgoing.append(bytes(data))

    async def drain(self):
        while self.outgoing:
            try:
                # One write (obfuscation header or MTProto envelope) per WS message.
                await self.socket.send(self.outgoing.pop(0))
            except WebSocketException as exc:
                raise ConnectionError("Telegram WebSocket closed") from exc

    def is_closing(self):
        return self.closing is not None

    def close(self):
        if self.closing is None:
            self.closing = asyncio.create_task(self.socket.close())

    async def wait_closed(self):
        if self.closing is not None:
            await self.closing
        else:
            await self.socket.wait_closed()


def connection_class(override=None):
    # Reuse Telethon's own AES-CTR obfuscation and packet framing.
    from telethon.network.connection.tcpobfuscated import ConnectionTcpObfuscated

    class ConnectionWss(ConnectionTcpObfuscated):
        async def _connect(self, timeout=None, ssl=None):
            host, address = endpoint(self._dc_id, override)
            stream = None
            try:
                socket = await connect(
                    f"wss://{host}/apiws", host=address, port=443,
                    server_hostname=host, ssl=tls.create_default_context(),
                    subprotocols=["binary"], compression=None, proxy=None,
                    open_timeout=timeout or 8, close_timeout=1, ping_interval=None,
                    max_size=16 * 1024 * 1024,
                )
                stream = WebSocketStream(socket)
                if socket.subprotocol != "binary":
                    raise ConnectionError("Missing WebSocket binary subprotocol")
                self._reader = self._writer = stream
                self._codec = self.packet_codec(self)
                self._init_conn()
                await self._writer.drain()
            except BaseException as exc:
                if stream:
                    stream.close()
                    await stream.wait_closed()
                if isinstance(exc, WebSocketException):
                    raise ConnectionError("Telegram WebSocket handshake failed") from exc
                raise

    return ConnectionWss
