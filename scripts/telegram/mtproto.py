"""Private, one-request MTProto bridge. Credentials arrive on stdin, never argv/files."""
import asyncio
import json
import logging
import sys

logging.disable(logging.CRITICAL)


def digits(value):
    return str(value or "").lstrip("+")


async def run(data):
    from telethon import TelegramClient, errors, functions, types
    from telethon.sessions import StringSession

    operation = data["operation"]
    if operation not in {"send_code", "code", "password", "check", "bots", "tokens", "communities", "logout"}:
        return {"status": "error"}

    session = StringSession(data.get("session") or "")
    transport = data.get("transport", "tcp")
    options = {}
    if transport == "wss":
        from wss import connection_class
        options["connection"] = connection_class(data.get("wss_ip"))
    elif transport != "tcp":
        return {"status": "unavailable"}
    client = TelegramClient(
        session, int(data["api_id"]), data["api_hash"],
        receive_updates=False, request_retries=0, connection_retries=0,
        auto_reconnect=False, flood_sleep_threshold=0, timeout=8, **options,
    )
    try:
        await client.connect()
        if operation == "send_code":
            sent = await client.send_code_request(data["phone"])
            if not getattr(sent, "phone_code_hash", None):
                return {"status": "error"}
            return {"status": "code_required", "session": session.save(), "code_hash": sent.phone_code_hash}

        if operation in {"code", "password"}:
            # Recover a successful authorization if Telegram accepted the preceding
            # request but the HTTP response was lost. Never create a new account.
            if not await client.is_user_authorized():
                if operation == "code":
                    try:
                        await client.sign_in(
                            phone=data["phone"], code=data["code"],
                            phone_code_hash=data["code_hash"],
                        )
                    except errors.SessionPasswordNeededError:
                        return {"status": "password_required", "session": session.save()}
                else:
                    await client.sign_in(password=data["password"])

        if not await client.is_user_authorized():
            return {"status": "unauthorized"}
        me = await client.get_me()
        if not me or me.bot or digits(getattr(me, "phone", "")) != digits(data["phone"]):
            # Do not expose a different account's data or use an unexpected session.
            return {"status": "identity_mismatch"}
        if data.get("expected_id") and str(me.id) != str(data["expected_id"]):
            return {"status": "identity_mismatch"}

        if operation == "logout":
            return {"status": "logged_out" if await client.log_out() else "error"}

        result = {
            "status": "authorized", "session": session.save(),
            "id": str(me.id), "phone": "+" + digits(me.phone),
            "username": getattr(me, "username", None),
            "profile_name": " ".join(x for x in (getattr(me, "first_name", None), getattr(me, "last_name", None)) if x)[:255] or None,
            "is_premium": bool(getattr(me, "premium", False)),
        }
        if operation in {"bots", "tokens"}:
            entries = await client(functions.bots.GetAdminedBotsRequest())
            if not isinstance(entries, list):
                return {"status": "tokens_response_invalid" if operation == "tokens" else "error"}
            result["bots"] = [
                {
                    "id": str(bot.id), "name": getattr(bot, "first_name", None),
                    "username": getattr(bot, "username", None),
                }
                for bot in entries
                if getattr(bot, "bot", False) and getattr(bot, "id", None)
            ]
            if len(result["bots"]) != len(entries):
                return {"status": "tokens_response_invalid" if operation == "tokens" else "error"}
            if operation == "tokens":
                from botfather import load_tokens
                result["tokens"], issue = await load_tokens(
                    client, entries, data.get("bot_ids"), types.KeyboardButtonCallback,
                    functions.messages.GetBotCallbackAnswerRequest, errors.BotResponseTimeoutError,
                )
                if issue:
                    result["token_issue"] = issue
                del result["bots"]
        if operation == "communities":
            # getDialogs includes top-message data internally, but we neither request
            # message history nor return/store any message, private chat or contact.
            communities = []
            count = 0
            async for dialog in client.iter_dialogs(limit=2001, ignore_migrated=True):
                count += 1
                if count > 2000:
                    break
                peer = dialog.entity
                if isinstance(peer, types.Channel):
                    if getattr(peer, "left", False):
                        continue
                    peer_kind = "channel"
                    kind = "group" if getattr(peer, "megagroup", False) or getattr(peer, "gigagroup", False) else "channel"
                elif isinstance(peer, types.Chat):
                    if getattr(peer, "left", False) or getattr(peer, "deactivated", False):
                        continue
                    peer_kind, kind = "chat", "group"
                else:
                    continue
                role = "owner" if getattr(peer, "creator", False) else ("admin" if getattr(peer, "admin_rights", None) else "member")
                communities.append({
                    "id": str(peer.id), "peer_kind": peer_kind, "kind": kind,
                    "title": peer.title, "username": getattr(peer, "username", None),
                    "role": role,
                })
            result["communities"] = communities
            result["partial"] = count > 2000
        return result
    except (OSError, asyncio.TimeoutError):
        return {"status": "connection_error"}
    except (errors.PhoneCodeInvalidError, errors.PhoneCodeEmptyError):
        return {"status": "invalid_code"}
    except (errors.PhoneCodeExpiredError, errors.PhoneCodeHashEmptyError):
        return {"status": "expired"}
    except errors.PasswordHashInvalidError:
        return {"status": "invalid_password"}
    except (errors.FloodWaitError, errors.PhoneNumberFloodError):
        return {"status": "rate_limited"}
    except (errors.AuthKeyUnregisteredError, errors.SessionRevokedError, errors.SessionExpiredError):
        return {"status": "unauthorized"}
    except (errors.PhoneNumberUnoccupiedError, errors.PhoneNumberInvalidError):
        return {"status": "phone_invalid"}
    except Exception:
        return {"status": "tokens_bridge_error" if operation == "tokens" else "error"}
    finally:
        try:
            await client.disconnect()
        except Exception:
            pass


def main():
    try:
        raw = sys.stdin.buffer.read(65537)
        if len(raw) > 65536:
            return {"status": "error"}
        data = json.loads(raw)
        return asyncio.run(asyncio.wait_for(run(data), timeout=24))
    except ImportError:
        return {"status": "unavailable"}
    except (OSError, asyncio.TimeoutError):
        return {"status": "connection_error"}
    except Exception:
        return {"status": "error"}


if __name__ == "__main__":
    # No exception traceback, network payloads or secrets to stdout/stderr.
    print(json.dumps(main(), ensure_ascii=True, separators=(",", ":")))
