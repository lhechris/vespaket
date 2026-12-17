"""FFBB client access and service lifecycle."""

from __future__ import annotations

import sqlite3
from pathlib import Path
from typing import Any

from ._utils import FFBBServiceError, _get

try:
    from ffbb_data_client import FFBBDataClient
except ImportError:
    FFBBDataClient = None


class FFBBClientService:
    def __init__(
        self,
        client: Any | None = None,
        database_path: str | Path | None = None,
    ) -> None:
        # Créé une seule fois : la résolution des tokens est coûteuse.
        if client is None:
            if FFBBDataClient is None:
                raise FFBBServiceError(
                    "Le package ffbb-data-client n'est pas installé "
                    "(pip install ffbb-data-client)."
                )
            client = FFBBDataClient.create()
        self.client = client
        if database_path is None:
            database_path = (
                Path(__file__).resolve().parent.parent.parent
                / "database"
                / "database.sqlite"
            )
        self.con = sqlite3.connect(database_path)


    def close(self) -> None:
        if self.con is not None:
            self.con.commit()
            self.con.close()
            self.con = None


    def __enter__(self) -> "FFBBService":
        return self


    def __exit__(self, exc_type: Any, exc: Any, tb: Any) -> None:
        self.close()


    def get_club_id(self, search: str) -> int | None:
        """Retourne l'id du premier organisme (club) trouvé, nécessaire pour chaque requête."""
        try:
            result = self.client.search_organismes(search)
        except Exception as e:
            raise FFBBServiceError(f"Erreur FFBB : {e}") from e

        for hit in _get(result, "hits", None) or []:
            club_id = _get(hit, "id")
            if club_id is not None:
                return int(club_id)
        return None


    def get_teams(self, club_id: str | int) -> list:
        """Retourne les équipes (engagements) d'un club."""
        try:
            organisme = self.client.get_organisme(int(club_id))
        except Exception as e:
            raise FFBBServiceError(f"Erreur FFBB : {e}") from e

        teams = _get(organisme, "engagements")
        if not isinstance(teams, list):
            raise ValueError("La réponse FFBB ne contient pas les équipes du club.")
        return teams


    def get_poule(self, poule_id: str | int) -> Any:
        """Retourne les infos d'une poule, avec ses rencontres."""
        try:
            poule = self.client.get_poule(int(poule_id))
        except Exception as e:
            raise FFBBServiceError(f"Erreur FFBB : {e}") from e

        if not isinstance(_get(poule, "rencontres"), list):
            raise ValueError("La réponse FFBB ne contient pas les rencontres de la poule.")
        return poule


    def get_rencontre(self, rencontre_id: str | int) -> Any:
        """Retourne les infos d'une rencontre"""
        try:
            rencontre = self.client.get_rencontre(int(rencontre_id))
        except Exception as e:
            raise FFBBServiceError(f"Erreur FFBB : {e}") from e

        return rencontre


    def get_competition(self, competition_id: str | int) -> Any:
        """Retourne les infos d'une compétition."""
        try:
            return self.client.get_competition(int(competition_id))
        except Exception as e:
            raise FFBBServiceError(f"Erreur FFBB : {e}") from e

    def get_salle(self,salle_id) :
        """Retourne les infos d'une salle."""
        if salle_id is None : 
            return None
        try:
            return self.client.get_salle(int(salle_id))
        except Exception as e:
            raise FFBBServiceError(f"Erreur FFBB : {e}") from e


    def get_classement(self, poule_id: str | int) -> list:
        """Retourne le classement d'une poule.

        Pas d'endpoint /classement dédié repéré dans la doc du client :
        le classement est lu sur la poule (champ `classements`).
        """
        poule = self.get_poule(poule_id)
        ranking = _get(poule, "classements")
        if ranking is None:
            ranking = _get(poule, "classement")
        if not isinstance(ranking, list):
            #raise ValueError("La réponse FFBB ne contient pas le classement de la poule.")
            print("La réponse FFBB ne contient pas le classement de la poule.")
        return ranking

