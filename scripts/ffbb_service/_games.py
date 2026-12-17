"""Game, team, and matchday synchronization."""

from __future__ import annotations

import json
from typing import Any

from ._utils import _as_int, _dump, _get


class GamesMixin:
    def refreshGames(self, champId, competitionId, pouleId, ffbbrencontres) -> None:
        for ffbbrencontre in ffbbrencontres:
            gamedayId = self.updateOrCreateGameDay(champId, pouleId, ffbbrencontre)

            engagement1 =  _get(ffbbrencontre, "idEngagementEquipe1")
            engagement2 =  _get(ffbbrencontre, "idEngagementEquipe2")

            if engagement1 is None or engagement2 is None :
                rencontre = self.get_rencontre(_get(ffbbrencontre,"id"))
                engagementId1 =  _get(rencontre, "idEngagementEquipe1")
                engagementId2 =  _get(rencontre, "idEngagementEquipe2")
                engagementName1 = _get(rencontre, "nomEquipe1")
                engagementName2 = _get(rencontre, "nomEquipe2")
                salle = self.get_salle(_get(rencontre,"salle"))

            else :
                engagementId1 = str(_get(engagement1, "id"))
                engagementId2 = str(_get(engagement2, "id"))
                engagementName1 = _get(engagement1, "nom")
                engagementName2 = _get(engagement2, "nom")
                salle = _get(ffbbrencontre,"salle")

                rencontre = ffbbrencontre

            team1Id = self.updateOrCreateTeam(champId,engagementId1,engagementName1)
            team2Id = self.updateOrCreateTeam(champId,engagementId2,engagementName2)

            self.updateOrCreateGame(
                champId, gamedayId, team1Id, team2Id, rencontre,salle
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
                (champId, number, date.isoformat(), f"{pouleId}:{number}"),
            )
            gamedayId = cur.lastrowid

        return gamedayId


    def updateOrCreateGame(self, champId, gamedayId, team1Id, team2Id, ffbbrencontre,salle):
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


    def updateOrCreateTeam(self, champId, ffbbteamId,ffbbteamName):
        if ffbbteamId is None or ffbbteamName is None:
            print("Impossible de cree l'equipe")
            return None

        cur = self.con.cursor()

        if 'labarthe' in ffbbteamName.lower() :
            res = cur.execute(
                "SELECT id,championship_id,team_id,name,source,external_id "
                "FROM championship_teams "
                "WHERE championship_id=? AND team_id is not null",
                (champId,),
            )
        else :
            res = cur.execute(
                "SELECT id,championship_id,team_id,name,source,external_id "
                "FROM championship_teams "
                "WHERE championship_id=? AND external_id=?",
                (champId, ffbbteamId),
            )

        ct = res.fetchone()
        teamId = None

        if ct is None:
            cur.execute(
                "INSERT INTO championship_teams "
                "(championship_id,name,source,external_id) "
                "VALUES(?, ?, 'desimone', ?)",
                (champId, str(ffbbteamName), ffbbteamId),
            )
            teamId = cur.lastrowid
        else:
            teamId = ct[0]
            cur.execute(
                "UPDATE championship_teams "
                "SET name=?, source='desimone', external_id=? "
                "WHERE id=?",
                (str(ffbbteamName), ffbbteamId, teamId),
            )

        return teamId

