"""Championship and standings synchronization."""

from __future__ import annotations

from datetime import datetime
from typing import Any

from ._utils import FFBBServiceError, _as_int, _get


class ChampionshipMixin:
    def checkNewChampionships(self, club_id: str) -> int:
        cur = self.con.cursor()

        teams = self.get_teams(club_id)
        existing_ids = {
            str(row[0])
            for row in cur.execute(
                "SELECT external_id FROM championships "
                "WHERE source='desimone' AND external_id IS NOT NULL"
            )
        }
        competitions: dict[str, Any] = {}
        inserted = 0

        def external_id(value: Any) -> str | None:
            if value is None:
                return None
            identifier = _get(value, "id", value)
            text = str(identifier).strip()
            return text if text and text.lower() not in {"none", "null"} else None

        for engagement in teams:
            competition_ref = _get(engagement, "idCompetition")
            competition_id = external_id(competition_ref)
            if competition_id is None:
                competition_id = external_id(_get(engagement, "competition_id"))
            if competition_id is None or competition_id in existing_ids:
                continue

            pool_ref = _get(engagement, "idPoule")
            if pool_ref is None:
                pool_ref = _get(engagement, "poule_id")
            pool_id = external_id(pool_ref)
            if pool_id is None:
                continue

            if competition_id not in competitions:
                competitions[competition_id] = self.get_competition(competition_id)
            competition = competitions[competition_id]

            pools = []
            for phase in _get(competition, "phases", []) or []:
                pools.extend(_get(phase, "poules", []) or [])
            if not pools:
                pools = _get(competition, "poules", []) or []
            pool = next(
                (
                    candidate
                    for candidate in pools
                    if external_id(candidate) == pool_id
                ),
                pool_ref,
            )

            name = _get(competition, "nom") or _get(competition_ref, "nom")
            season = _get(competition, "saison")
            if not name or season is None:
                raise FFBBServiceError(
                    f"La compétition FFBB {competition_id} ne contient pas "
                    "son nom ou sa saison."
                )

            category = _get(_get(competition, "categorie"), "code")
            division = _get(competition, "code")
            pool_name = _get(pool, "nom")
            with self.con:
                cur.execute(
                    "INSERT INTO championships "
                    "(name,season,category,division,pool,status,source,"
                    "external_id,pool_external_id) "
                    "VALUES(?,?,?,?,?,'active','desimone',?,?)",
                    (
                        str(name),
                        str(season),
                        category,
                        division,
                        pool_name,
                        competition_id,
                        pool_id,
                    ),
                )
            existing_ids.add(competition_id)
            inserted += 1

        return inserted


    def refreshChampionships(self) -> None:
        cur = self.con.cursor()

        for row in cur.execute(
            "SELECT id,external_id,pool_external_id "
            "FROM championships "
            "WHERE source='desimone' "
            "AND external_id IS NOT NULL "
            "AND pool_external_id IS NOT NULL "
            "AND id=38 ORDER BY id "
        ):
            champId, competitionId, pouleId = row
            if competitionId is None:
                continue
            print("Id {} competitionId {} pouleId {} ".format(champId,competitionId,pouleId),end="")
            ffbbcompet = self.get_competition(competitionId)
            #print(_dump(ffbbcompet))
            phases =  _get(ffbbcompet, "phases", [])
            if len(phases) > 0 :
                for phase in phases :
                    for poule in _get(phase, "poules", []) or []:
                        if str(_get(poule, "id")) != str(pouleId):                        
                            continue
                        rencontres = _get(poule, "rencontres", [])
                        if not isinstance(rencontres, list):
                            raise ValueError("La réponse FFBB ne contient pas les rencontres de la poule.")
                        print("{} rencontres".format(len(rencontres)))
                        self.refreshGames(champId, competitionId, pouleId, rencontres)
                        self.refreshStanding(champId, self.get_classement(pouleId))
            else :
                #il n'y a pas de phase on cherche s'il n'y a pas des poules
                for poule in _get(ffbbcompet, "poules", []) or []:
                    if str(_get(poule, "id")) != str(pouleId):                        
                        continue
                    #on cherche la poule maintenant
                    ffbbpoule = self.get_poule(pouleId)
                    #print(_dump(ffbbpoule))
                    rencontres = _get(ffbbpoule, "rencontres", [])
                    if not isinstance(rencontres, list):
                        raise ValueError("La réponse FFBB ne contient pas les rencontres de la poule.")
                    print("{} rencontres".format(len(rencontres)))
                    #print(_dump(rencontres))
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

