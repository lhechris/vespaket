import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path


sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from ffbb_service import FFBBService, FFBBServiceError


SCHEMA = """
CREATE TABLE championships (
    id INTEGER PRIMARY KEY,
    name VARCHAR NOT NULL,
    season VARCHAR NOT NULL,
    category VARCHAR,
    division VARCHAR,
    pool VARCHAR,
    status VARCHAR NOT NULL DEFAULT 'active',
    source VARCHAR NOT NULL DEFAULT 'manual',
    external_id VARCHAR,
    pool_external_id VARCHAR
);
CREATE TABLE championship_gamedays (
    id INTEGER PRIMARY KEY,
    championship_id INTEGER NOT NULL,
    number INTEGER NOT NULL,
    label VARCHAR,
    date DATE,
    source VARCHAR NOT NULL DEFAULT 'manual',
    external_id VARCHAR,
    UNIQUE(championship_id, number),
    UNIQUE(championship_id, source, external_id)
);
CREATE TABLE championship_teams (
    id INTEGER PRIMARY KEY,
    championship_id INTEGER NOT NULL,
    team_id INTEGER,
    name VARCHAR NOT NULL,
    source VARCHAR NOT NULL DEFAULT 'manual',
    external_id VARCHAR,
    UNIQUE(championship_id, source, external_id)
);
CREATE TABLE championship_games (
    id INTEGER PRIMARY KEY,
    matchday_id INTEGER,
    home_team_id INTEGER NOT NULL,
    away_team_id INTEGER NOT NULL,
    scheduled_at DATETIME,
    home_score INTEGER,
    away_score INTEGER,
    status VARCHAR NOT NULL DEFAULT 'scheduled',
    location VARCHAR,
    source VARCHAR NOT NULL DEFAULT 'manual',
    external_id VARCHAR,
    UNIQUE(source, external_id)
);
CREATE TABLE championship_standing_snapshots (
    id INTEGER PRIMARY KEY,
    championship_id INTEGER NOT NULL,
    matchday_id INTEGER,
    captured_at DATETIME NOT NULL,
    source VARCHAR NOT NULL DEFAULT 'manual',
    external_id VARCHAR,
    UNIQUE(source, external_id)
);
CREATE TABLE championship_standing_entries (
    id INTEGER PRIMARY KEY,
    standing_snapshot_id INTEGER NOT NULL,
    championship_team_id INTEGER NOT NULL,
    rank INTEGER NOT NULL,
    played INTEGER NOT NULL DEFAULT 0,
    won INTEGER NOT NULL DEFAULT 0,
    lost INTEGER NOT NULL DEFAULT 0,
    points_for INTEGER NOT NULL DEFAULT 0,
    points_against INTEGER NOT NULL DEFAULT 0,
    points INTEGER NOT NULL DEFAULT 0,
    penalty_points INTEGER NOT NULL DEFAULT 0,
    UNIQUE(standing_snapshot_id, championship_team_id),
    UNIQUE(standing_snapshot_id, rank)
);
"""


class FakeClient:
    def search_organismes(self, search):
        return {"hits": [{"id": "12374", "nom": "AS LABARTHE"}]}

    def get_organisme(self, club_id):
        return {"engagements": [{"id": "42", "nom": "Equipe"}]}

    def get_poule(self, poule_id):
        return {"classement": [{"position": 1}], "rencontres": []}

    def get_competition(self, competition_id):
        return {
            "phases": [
                {
                    "id": competition_id,
                    "poules": [
                        {
                            "id": "poule-1",
                            "nom": "Poule C",
                            "rencontres": [
                                {
                                    "id": "rencontre-1",
                                    "numeroJournee": "1",
                                    "date_rencontre": "2026-11-28T15:00:00",
                                    "joue": 1,
                                    "resultatEquipe1": "59",
                                    "resultatEquipe2": "15",
                                    "idEngagementEquipe1": {"id": "team-1", "nom": "Team O'One"},
                                    "idEngagementEquipe2": {"id": "team-2", "nom": "Team Two"},
                                    "salle": {"libelle": "Gymnase Test", "commune": {"libelle": "Labarthe"}},
                                }
                            ],
                        }
                    ],
                }
            ]
        }


class ChampionshipClient:
    def get_organisme(self, club_id):
        return {
            "engagements": [
                {
                    "idCompetition": {"id": "competition-1"},
                    "idPoule": {"id": "pool-1"},
                },
                {
                    "idCompetition": {
                        "id": "200000002",
                        "nom": "Old competition",
                    },
                    "idPoule": {"id": "pool-2"},
                },
                {
                    "idCompetition": {"id": "200000002"},
                    "idPoule": {"id": "pool-2"},
                },
            ]
        }

    def get_competition(self, competition_id):
        return {
            "id": competition_id,
            "nom": "Regional U15",
            "saison": "1037",
            "code": "DFU15-3",
            "categorie": {"code": "U15"},
            "phases": [
                {"poules": [{"id": "pool-2", "nom": "Poule B"}]}
            ],
        }


class SalleModel:
    def __init__(self, libelle):
        self.libelle = libelle


class EncounterModel:
    def model_dump(self):
        return {
            "id": "rencontre-model",
            "commune": SalleModel("Labarthe"),
        }


class FFBBServiceTests(unittest.TestCase):
    def setUp(self):
        handle = tempfile.NamedTemporaryFile(suffix=".sqlite", delete=False)
        handle.close()
        self.database_path = Path(handle.name)
        with sqlite3.connect(self.database_path) as con:
            con.executescript(SCHEMA)
            con.execute(
                "INSERT INTO championships "
                "(id,name,season,status,source,external_id,pool_external_id) "
                "VALUES(1,'Test','1037','active','desimone','competition-1','poule-1')"
            )
        self.service = FFBBService(FakeClient(), self.database_path)

    def tearDown(self):
        self.service.close()
        self.database_path.unlink(missing_ok=True)

    def test_search_and_club_data_support_dict_responses(self):
        self.assertEqual(self.service.get_club_id("Labarthe"), 12374)
        self.assertEqual(self.service.get_teams(12374)[0]["id"], "42")
        self.assertEqual(self.service.get_poule("123456")["classement"][0]["position"], 1)
        self.assertEqual(self.service.get_classement("123456")[0]["position"], 1)

    def test_check_new_championships_inserts_missing_competitions_once(self):
        self.service.client = ChampionshipClient()

        inserted = self.service.checkNewChampionships("12374")

        self.assertEqual(inserted, 1)
        row = self.service.con.execute(
            "SELECT name,season,category,division,pool,status,source,"
            "external_id,pool_external_id FROM championships "
            "WHERE external_id='200000002'"
        ).fetchone()
        self.assertEqual(
            row,
            (
                "Regional U15",
                "1037",
                "U15",
                "DFU15-3",
                "Poule B",
                "active",
                "desimone",
                "200000002",
                "pool-2",
            ),
        )
        self.assertEqual(
            self.service.con.execute(
                "SELECT COUNT(*) FROM championships WHERE external_id='200000002'"
            ).fetchone()[0],
            1,
        )

    def test_team_insert_uses_parameters_and_preserves_apostrophe(self):
        team_id = self.service.updateOrCreateTeam(
            1, {"id": "team-1", "nom": "Team O'One"}
        )
        self.service.con.commit()

        row = self.service.con.execute(
            "SELECT name,external_id FROM championship_teams WHERE id=?",
            (team_id,),
        ).fetchone()
        self.assertEqual(row, ("Team O'One", "team-1"))

    def test_game_day_and_game_are_inserted_and_updated(self):
        rencontre = {
            "id": "rencontre-1",
            "numeroJournee": "1",
            "date_rencontre": "2026-11-28T15:00:00",
            "joue": 1,
            "resultatEquipe1": "59",
            "resultatEquipe2": "15",
            "salle": {"libelle": "Gymnase Test"},
        }

        team1 = self.service.updateOrCreateTeam(
            1, {"id": "team-1", "nom": "Team One"}
        )
        team2 = self.service.updateOrCreateTeam(
            1, {"id": "team-2", "nom": "Team Two"}
        )
        gameday_id = self.service.updateOrCreateGameDay(1, "poule-1", rencontre)
        game_id = self.service.updateOrCreateGame(
            1, gameday_id, team1, team2, rencontre
        )
        self.service.con.commit()

        gameday = self.service.con.execute(
            "SELECT number,date,source,external_id "
            "FROM championship_gamedays WHERE id=?",
            (gameday_id,),
        ).fetchone()
        game = self.service.con.execute(
            "SELECT home_score,away_score,status,location,external_id "
            "FROM championship_games WHERE id=?",
            (game_id,),
        ).fetchone()
        self.assertEqual(gameday, (1, "2026-11-28T15:00:00", "desimone", "poule-1:1"))
        self.assertEqual(game[:4], (59, 15, "completed", 'JSON:{"libelle": "Gymnase Test"}'))
        self.assertEqual(game[4], "rencontre-1")

    def test_unplayed_meeting_normalizes_none_scores_and_scheduled_status(self):
        rencontre = {
            "id": "rencontre-2",
            "numeroJournee": "2",
            "date_rencontre": "2026-12-05T15:00:00",
            "joue": 0,
            "resultatEquipe1": "None",
            "resultatEquipe2": "None",
            "salle": None,
        }
        team1 = self.service.updateOrCreateTeam(
            1, {"id": "team-1", "nom": "Team One"}
        )
        team2 = self.service.updateOrCreateTeam(
            1, {"id": "team-2", "nom": "Team Two"}
        )
        gameday_id = self.service.updateOrCreateGameDay(1, "poule-1", rencontre)
        game_id = self.service.updateOrCreateGame(
            1, gameday_id, team1, team2, rencontre
        )
        self.service.con.commit()
        game = self.service.con.execute(
            "SELECT home_score,away_score,status,location "
            "FROM championship_games WHERE id=?",
            (game_id,),
        ).fetchone()
        self.assertEqual(game, (None, None, "scheduled", None))

    def test_refresh_games_supports_real_dict_shape(self):
        rencontres = FakeClient().get_competition("competition-1")["phases"][0]["poules"][0]["rencontres"]
        self.service.refreshGames(1, "competition-1", "poule-1", rencontres)

        row = self.service.con.execute(
            "SELECT home_score,away_score,status "
            "FROM championship_games"
        ).fetchone()
        self.assertEqual(row, (59, 15, "completed"))

    def test_nested_ffbb_models_are_serialized_in_game_location(self):
        rencontre = {
            "id": "rencontre-model",
            "numeroJournee": "3",
            "date_rencontre": "2026-12-12T15:00:00",
            "joue": 0,
            "resultatEquipe1": "None",
            "resultatEquipe2": "None",
            "salle": EncounterModel(),
        }
        team1 = self.service.updateOrCreateTeam(
            1, {"id": "team-1", "nom": "Team One"}
        )
        team2 = self.service.updateOrCreateTeam(
            1, {"id": "team-2", "nom": "Team Two"}
        )
        gameday_id = self.service.updateOrCreateGameDay(1, "poule-1", rencontre)
        game_id = self.service.updateOrCreateGame(
            1, gameday_id, team1, team2, rencontre
        )

        location = self.service.con.execute(
            "SELECT location FROM championship_games WHERE id=?",
            (game_id,),
        ).fetchone()[0]
        self.assertEqual(
            location,
            'JSON:{"id": "rencontre-model", "commune": {"libelle": "Labarthe"}}',
        )

    def test_round_ids_are_unique_and_matchday_is_upserted(self):
        first_round = {
            "numeroJournee": "1",
            "date_rencontre": "2026-11-28T15:00:00",
        }
        second_round = {
            "numeroJournee": "2",
            "date_rencontre": "2026-12-05T15:00:00",
        }

        first_id = self.service.updateOrCreateGameDay(1, "poule-1", first_round)
        second_id = self.service.updateOrCreateGameDay(1, "poule-1", second_round)
        repeated_first_id = self.service.updateOrCreateGameDay(
            1, "poule-1", first_round
        )

        rows = self.service.con.execute(
            "SELECT number,external_id FROM championship_gamedays "
            "ORDER BY number"
        ).fetchall()
        self.assertEqual(first_id, repeated_first_id)
        self.assertNotEqual(first_id, second_id)
        self.assertEqual(rows, [(1, "poule-1:1"), (2, "poule-1:2")])

    def test_refresh_standing_replaces_entries_and_links_latest_completed_round(self):
        team1_id = self.service.updateOrCreateTeam(
            1, {"id": "team-1", "nom": "Team One"}
        )
        team2_id = self.service.updateOrCreateTeam(
            1, {"id": "team-2", "nom": "Team Two"}
        )
        completed_matchday_id = self.service.updateOrCreateGameDay(
            1,
            "poule-1",
            {"numeroJournee": "3", "date_rencontre": "2026-12-12T15:00:00"},
        )
        self.service.con.execute(
            "INSERT INTO championship_games "
            "(matchday_id,home_team_id,away_team_id,status,source,external_id) "
            "VALUES(?,?,?,'completed','desimone','played-game')",
            (completed_matchday_id, team1_id, team2_id),
        )
        ranking = [
            {
                "id_engagement": {"id": "team-1", "nom": "Team One"},
                "position": "1",
                "match_joues": "5",
                "gagnes": "4",
                "perdus": "1",
                "paniers_marques": "240",
                "paniers_encaisses": "180",
                "points": "9",
                "penalites_arbitrage": "1",
                "penalites_entraineur": "2",
                "penalites_diverses": "3",
            },
            {
                "id_engagement": {"id": "team-2", "nom": "Team Two"},
                "position": "2",
                "match_joues": "5",
                "gagnes": "3",
                "perdus": "2",
                "paniers_marques": "190",
                "paniers_encaisses": "200",
                "points": "8",
            },
        ]

        snapshot_id = self.service.refreshStanding(1, ranking)
        first_entries = self.service.con.execute(
            "SELECT championship_team_id,rank,played,won,lost,points_for,"
            "points_against,points,penalty_points "
            "FROM championship_standing_entries "
            "WHERE standing_snapshot_id=? ORDER BY rank",
            (snapshot_id,),
        ).fetchall()
        snapshot = self.service.con.execute(
            "SELECT matchday_id,source,external_id "
            "FROM championship_standing_snapshots WHERE id=?",
            (snapshot_id,),
        ).fetchone()
        self.assertEqual(
            first_entries,
            [
                (team1_id, 1, 5, 4, 1, 240, 180, 9, 6),
                (team2_id, 2, 5, 3, 2, 190, 200, 8, 0),
            ],
        )
        self.assertEqual(
            snapshot, (completed_matchday_id, "desimone", "poule-1")
        )

        updated_id = self.service.refreshStanding(1, ranking[:1])
        remaining_entries = self.service.con.execute(
            "SELECT championship_team_id FROM championship_standing_entries "
            "WHERE standing_snapshot_id=?",
            (snapshot_id,),
        ).fetchall()
        self.assertEqual(updated_id, snapshot_id)
        self.assertEqual(remaining_entries, [(team1_id,)])

    def test_refresh_standing_raises_when_ranked_team_is_not_imported(self):
        with self.assertRaisesRegex(FFBBServiceError, "absente du championnat"):
            self.service.refreshStanding(
                1,
                [
                    {
                        "id_engagement": {
                            "id": "unknown-team",
                            "nom": "Unknown Team",
                        },
                        "position": 1,
                    }
                ],
            )
        self.assertEqual(
            self.service.con.execute(
                "SELECT COUNT(*) FROM championship_standing_snapshots"
            ).fetchone()[0],
            0,
        )


if __name__ == "__main__":
    unittest.main()
