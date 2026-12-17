"""Helpers for handling FFBB API responses."""

from __future__ import annotations

from dataclasses import fields, is_dataclass
from datetime import date, datetime
from enum import Enum
from typing import Any


class FFBBServiceError(RuntimeError):
    """Erreur lors de l'appel aux données FFBB."""


def _get(obj: Any, name: str, default: Any = None) -> Any:
    """Lit un champ sur un modèle Pydantic ou sur un dict."""
    if obj is None:
        return default
    if isinstance(obj, dict):
        return obj.get(name, default)
    return getattr(obj, name, default)

def _dump(obj: Any) -> Any:
    """Convertit un modèle Pydantic en dict/list natifs (équivalent de ->json())."""
    if hasattr(obj, "model_dump"):
        return _dump(obj.model_dump())
    if hasattr(obj, "dict") and callable(obj.dict):
        return _dump(obj.dict())
    if is_dataclass(obj) and not isinstance(obj, type):
        return {field.name: _dump(getattr(obj, field.name)) for field in fields(obj)}
    if isinstance(obj, dict):
        return {key: _dump(value) for key, value in obj.items()}
    if isinstance(obj, (list, tuple)):
        return [_dump(o) for o in obj]
    if isinstance(obj, (set, frozenset)):
        return [_dump(o) for o in obj]
    if isinstance(obj, (date, datetime)):
        return obj.isoformat()
    if isinstance(obj, Enum):
        return _dump(obj.value)
    if hasattr(obj, "__dict__"):
        return {
            key: _dump(value)
            for key, value in vars(obj).items()
            if not key.startswith("_")
        }
    slots = getattr(type(obj), "__slots__", ())
    if isinstance(slots, str):
        slots = (slots,)
    if slots:
        return {
            name: _dump(getattr(obj, name))
            for name in slots
            if not name.startswith("_") and hasattr(obj, name)
        }
    return obj

def _as_int(value: Any) -> int | None:
    if value is None:
        return None
    try:
        text = str(value).strip()
        if not text or text.lower() in {"none", "null", "nan"}:
            return None
        return int(text)
    except (TypeError, ValueError):
        return None
