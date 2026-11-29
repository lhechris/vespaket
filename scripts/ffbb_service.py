"""Équivalent Python de DesimoneService, basé sur ffbb-data-client.

    pip install ffbb-data-client

Le client interroge directement les API FFBB (Directus + Meilisearch),
sans passer par ffbb-api.desimone.fr. Les tokens sont résolus
automatiquement par FFBBDataClient.create().
"""

from __future__ import annotations

from typing import Any

try:
    from ffbb_data_client import FFBBDataClient
except ImportError:
    FFBBDataClient = None

import sqlite3
import json
from dataclasses import fields, is_dataclass
from datetime import date, datetime
from enum import Enum
from pathlib import Path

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


class FFBBService:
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
            database_path = Path(__file__).resolve().parent.parent / "database" / "database.sqlite"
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

    def get_competition(self, competition_id: str | int) -> Any:
        """Retourne les infos d'une compétition."""
        try:
            return self.client.get_competition(int(competition_id))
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
            raise ValueError("La réponse FFBB ne contient pas le classement de la poule.")
        return ranking


    def refreshChampionships(self) -> None:
        cur = self.con.cursor()

        for row in cur.execute(
            "SELECT id,external_id,pool_external_id "
            "FROM championships "
            "WHERE source='desimone' "
            "AND external_id IS NOT NULL "
            "AND pool_external_id IS NOT NULL"
        ):
            champId, competitionId, pouleId = row
            if competitionId is None:
                continue
            ffbbcompet = self.get_competition(competitionId)
            for phase in _get(ffbbcompet, "phases", []) or []:
                for poule in _get(phase, "poules", []) or []:
                    if str(_get(poule, "id")) != str(pouleId):
                        continue
                    rencontres = _get(poule, "rencontres", [])
                    if not isinstance(rencontres, list):
                        raise ValueError("La réponse FFBB ne contient pas les rencontres de la poule.")
                    print(
                        "  poule {} {} {} {} rencontres".format(
                            champId,
                            _get(poule, "id"),
                            _get(poule, "nom"),
                            len(rencontres),
                        )
                    )
                    self.refreshGames(champId, competitionId, pouleId, rencontres)
                    self.refreshStanding(champId, self.get_classement(pouleId))
        self.con.commit()

    def refreshStanding(self, champId, classement) -> int:
        """Remplace le snapshot de classement du championnat par les données FFBB."""
        if classement is None :
            return 0
        cur = self.con.cursor()
        championship = cur.execute(
            "SELECT external_id,pool_external_id "
            "FROM championships WHERE id=?",
            (champId,),
        ).fetchone()
        if championship is None:
            raise ValueError(f"Championnat introuvable : {champId}")

        competition_id, poule_id = championship
        external_id = str(poule_id or competition_id or "")
        if not external_id:
            raise ValueError("Le championnat ne contient pas d'identifiant FFBB.")

        entries = []
        for row in classement:
            engagement = _get(row, "id_engagement")
            if engagement is None:
                engagement = _get(row, "idEngagement")
            team_name = _get(engagement, "nom")
            if not team_name:
                team_name = _get(engagement, "name")
            if not team_name:
                continue

            team_external_id = _get(engagement, "id")
            if team_external_id is None:
                raise FFBBServiceError(
                    f"Le classement du championnat {champId} contient une équipe sans identifiant."
                )
            team = cur.execute(
                "SELECT id FROM championship_teams "
                "WHERE championship_id=? AND external_id=?",
                (champId, str(team_external_id)),
            ).fetchone()
            if team is None:
                raise FFBBServiceError(
                    f"Équipe FFBB {team_external_id} absente du championnat {champId}."
                )

            entries.append(
                (
                    team[0],
                    _as_int(_get(row, "position")) or 0,
                    _as_int(_get(row, "match_joues")) or 0,
                    _as_int(_get(row, "gagnes")) or 0,
                    _as_int(_get(row, "perdus")) or 0,
                    _as_int(_get(row, "paniers_marques")) or 0,
                    _as_int(_get(row, "paniers_encaisses")) or 0,
                    _as_int(_get(row, "points")) or 0,
                    sum(
                        _as_int(_get(row, field)) or 0
                        for field in (
                            "penalites_arbitrage",
                            "penalites_entraineur",
                            "penalites_diverses",
                        )
                    ),
                )
            )

        matchday = cur.execute(
            "SELECT gd.id FROM championship_gamedays gd "
            "JOIN championship_games g ON g.matchday_id=gd.id "
            "WHERE gd.championship_id=? AND g.status='completed' "
            "ORDER BY gd.number DESC LIMIT 1",
            (champId,),
        ).fetchone()
        matchday_id = matchday[0] if matchday else None
        captured_at = datetime.now().astimezone().isoformat(timespec="seconds")

        with self.con:
            snapshot = cur.execute(
                "SELECT id FROM championship_standing_snapshots "
                "WHERE championship_id=? AND source='desimone' AND external_id=?",
                (champId, external_id),
            ).fetchone()
            if snapshot is None:
                cur.execute(
                    "INSERT INTO championship_standing_snapshots "
                    "(championship_id,matchday_id,captured_at,source,external_id) "
                    "VALUES(?,?,?,'desimone',?)",
                    (champId, matchday_id, captured_at, external_id),
                )
                snapshot_id = cur.lastrowid
            else:
                snapshot_id = snapshot[0]
                cur.execute(
                    "UPDATE championship_standing_snapshots "
                    "SET matchday_id=?,captured_at=? WHERE id=?",
                    (matchday_id, captured_at, snapshot_id),
                )
                cur.execute(
                    "DELETE FROM championship_standing_entries "
                    "WHERE standing_snapshot_id=?",
                    (snapshot_id,),
                )

            cur.executemany(
                "INSERT INTO championship_standing_entries "
                "(standing_snapshot_id,championship_team_id,rank,played,won,lost,"
                "points_for,points_against,points,penalty_points) "
                "VALUES(?,?,?,?,?,?,?,?,?,?)",
                [
                    (snapshot_id, *entry)
                    for entry in entries
                ],
            )

        return snapshot_id

    def refreshGames(self, champId, competitionId, pouleId, ffbbrencontres) -> None:
        for ffbbrencontre in ffbbrencontres:
            gamedayId = self.updateOrCreateGameDay(champId, pouleId, ffbbrencontre)

            team1Id = self.updateOrCreateTeam(
                champId, _get(ffbbrencontre, "idEngagementEquipe1")
            )
            team2Id = self.updateOrCreateTeam(
                champId, _get(ffbbrencontre, "idEngagementEquipe2")
            )

            self.updateOrCreateGame(
                champId, gamedayId, team1Id, team2Id, ffbbrencontre
            )
        self.con.commit()

    def updateOrCreateGameDay(self, champId, pouleId, ffbbrencontre):
        cur = self.con.cursor()

        res = cur.execute(
            "SELECT id,championship_id,number,label,date,source,external_id "
            "FROM championship_gamedays "
            "WHERE championship_id=? AND number=?",
            (champId, _as_int(_get(ffbbrencontre, "numeroJournee"))),
        )
        cg = res.fetchone()
        gamedayId = None

        number = _as_int(_get(ffbbrencontre, "numeroJournee"))
        date = _get(ffbbrencontre, "date_rencontre")
        if number is None:
            raise ValueError("La rencontre ne contient pas numeroJournee.")

        if cg is not None:
            gamedayId = cg[0]
            cur.execute(
                "UPDATE championship_gamedays "
                "SET date=?, source='desimone', external_id=? "
                "WHERE id=?",
                (date.isoformat(), f"{pouleId}:{number}", gamedayId),
            )
        else:
            cur.execute(
                "INSERT INTO championship_gamedays "
                "(championship_id,number,date,source,external_id) "
                "VALUES(?,?,?, 'desimone',?)",
                (champId, number, date, f"{pouleId}:{number}"),
            )
            gamedayId = cur.lastrowid

        return gamedayId

    def updateOrCreateGame(self, champId, gamedayId, team1Id, team2Id, ffbbrencontre):
        cur = self.con.cursor()
        external_id = _get(ffbbrencontre, "id") or _get(ffbbrencontre, "numero")
        if external_id is None or not str(external_id).strip():
            raise ValueError("La rencontre ne contient pas d'identifiant.")
        external_id = str(external_id)
        res = cur.execute(
            "SELECT id,home_score,away_score "
            "FROM championship_games "
            "WHERE source='desimone' AND external_id=?",
            (external_id,),
        )
        cg = res.fetchone()
        gameId = None

        salle = _get(ffbbrencontre, "salle")
        if salle is not None:
            location = "JSON:" + json.dumps(_dump(salle), ensure_ascii=False)
        else:
            location = None

        if gamedayId is None or team1Id is None or team2Id is None:
            return

        home_score = _as_int(_get(ffbbrencontre, "resultatEquipe1"))
        away_score = _as_int(_get(ffbbrencontre, "resultatEquipe2"))
        status = (
            "completed"
            if _as_int(_get(ffbbrencontre, "joue", 0)) == 1
            and home_score is not None
            and away_score is not None
            else "scheduled"
        )

        if cg is None:
            cur.execute(
                "INSERT INTO championship_games "
                "(matchday_id,home_team_id,away_team_id,scheduled_at,"
                "home_score,away_score,status,location,source,external_id) "
                "VALUES(?,?,?,?,?,?,?,?, 'desimone',?)",
                (
                    gamedayId,
                    team1Id,
                    team2Id,
                    _get(ffbbrencontre, "date_rencontre").isoformat(),
                    home_score,
                    away_score,
                    status,
                    location,
                    external_id,
                ),
            )
            gameId = cur.lastrowid
        else:
            gameId = cg[0]
            cur.execute(
                "UPDATE championship_games "
                "SET home_team_id=?, away_team_id=?, scheduled_at=?, "
                "home_score=?, away_score=?, status=?, location=?, "
                "source='desimone', external_id=? "
                "WHERE id=?",
                (
                    team1Id,
                    team2Id,
                    _get(ffbbrencontre, "date_rencontre").isoformat(),
                    home_score,
                    away_score,
                    status,
                    location,
                    external_id,
                    gameId,
                ),
            )
        return gameId


    def updateOrCreateTeam(self, champId, ffbbteam):
        if ffbbteam is None:
            return None

        cur = self.con.cursor()
        external_id = str(_get(ffbbteam, "id"))
        if not external_id or external_id == "None":
            return None
        res = cur.execute(
            "SELECT id,championship_id,team_id,name,source,external_id "
            "FROM championship_teams "
            "WHERE championship_id=? AND external_id=?",
            (champId, external_id),
        )

        ct = res.fetchone()
        teamId = None

        name = _get(ffbbteam, "nom") or _get(ffbbteam, "name")
        if not name:
            name = "Equipe " + external_id

        if ct is None:
            cur.execute(
                "INSERT INTO championship_teams "
                "(championship_id,name,source,external_id) "
                "VALUES(?, ?, 'desimone', ?)",
                (champId, str(name), external_id),
            )
            teamId = cur.lastrowid
        else:
            teamId = ct[0]
            cur.execute(
                "UPDATE championship_teams "
                "SET name=?, source='desimone', external_id=? "
                "WHERE id=?",
                (str(name), external_id, teamId),
            )

        return teamId



if __name__ == "__main__":
    svc = FFBBService()

    #club_id = svc.get_club_id("Labarthe")
    #print("club_id :", club_id)
    club_id = 12374
    competitionid="200000002897360"
    #if club_id:
    #    for team in svc.get_teams(club_id):
    #        print(" -", _get(team, "nom") or _dump(team))

    # c = svc.get_competition(competitionid)
    # print("nom {} - S {} - {}".format(c.nom,c.sexe,c.saison))
    # for p in c.poules :
    #     print("  poule {} {}".format(p.id,p.nom))
    
    # for p in c.phases :
    #     print(" phase {} nom:{} liveStat:{} phase_code:{}".format(p.id,p.nom,p.liveStat,p.phase_code))
    #     for poule in p.poules :
    #         print("  poule {} {} {} rencontres".format(poule.id,poule.nom,len(poule.rencontres)))


    svc.refreshChampionships()
    svc.close()