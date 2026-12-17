"""FFBB service package and command-line entry point."""

from ._championships import ChampionshipMixin
from ._client import FFBBClientService
from ._games import GamesMixin
from ._utils import FFBBServiceError, _as_int, _dump, _get


class FFBBService(ChampionshipMixin, GamesMixin, FFBBClientService):
    """Facade combining FFBB access and database synchronization."""


def main() -> None:
    service = FFBBService()
    club_id = 12374
    service.checkNewChampionships(club_id)
    service.refreshChampionships()
    service.close()


__all__ = ["FFBBService", "FFBBServiceError", "main"]
