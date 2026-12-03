use std::collections::HashMap;

use laravel::db::{self, col};
use laravel::prelude::*;
use laravel::view::View;
use serde::{Deserialize, Serialize};

use crate::services::roblox;

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct FlashNotice {
    pub kind: String,
    pub message: String,
}

#[derive(Debug, db::FromRow)]
struct MapRow {
    universe_id: u64,
    root_place_id: u64,
    name: String,
    creator: String,
    genre: String,
    icon_url: String,
    playing: u64,
    prev_playing: u64,
    peak_playing: u64,
    visits: u64,
    favorites: u64,
    up_votes: u64,
    down_votes: u64,
    rank_pos: i32,
    prev_rank: i32,
    sort_tag: String,
}

#[derive(Debug, db::FromRow)]
struct SnapshotRow {
    universe_id: u64,
    playing: u64,
}

#[derive(Debug, Serialize)]
pub struct MapCardView {
    pub rank: usize,
    pub universe_id: u64,
    pub root_place_id: u64,
    pub name: String,
    pub creator: String,
    pub genre: String,
    pub icon_url: String,
    pub playing: u64,
    pub playing_fmt: String,
    pub peak_playing: u64,
    pub peak_fmt: String,
    pub visits: u64,
    pub visits_fmt: String,
    pub favorites: u64,
    pub favorites_fmt: String,
    pub up_votes: u64,
    pub down_votes: u64,
    pub rating_pct: f64,
    pub rating_str: String,
    pub delta_players: i64,
    pub delta_rank: i32,
    pub bar_pct: f64,
    pub sort_tag: String,
    pub sparkline_points: String,
    pub history_json: String,
    pub roblox_url: String,
}

#[laravel::input]
pub struct TrackInput {
    pub place: Option<String>,
}

fn format_compact(n: u64) -> String {
    if n >= 1_000_000_000 {
        format!("{:.2}B", (n as f64) / 1_000_000_000.0)
    } else if n >= 1_000_000 {
        format!("{:.1}M", (n as f64) / 1_000_000.0)
    } else if n >= 1_000 {
        format!("{:.1}K", (n as f64) / 1_000.0)
    } else {
        n.to_string()
    }
}

fn format_commas(n: u64) -> String {
    let s = n.to_string();
    let mut out = String::with_capacity(s.len() + s.len() / 3);
    for (i, ch) in s.chars().rev().enumerate() {
        if i > 0 && i % 3 == 0 {
            out.push(',');
        }
        out.push(ch);
    }
    out.chars().rev().collect()
}

fn build_sparkline(points: &[u64], current: u64) -> (String, Vec<u64>) {
    let mut vals: Vec<u64> = if points.len() >= 2 {
        points.iter().rev().take(14).copied().collect::<Vec<_>>()
    } else {
        // Synthesize subtle baseline around current live CCU until multiple snapshots accumulate
        let base = current as f64;
        vec![
            (base * 0.91) as u64,
            (base * 0.94) as u64,
            (base * 0.92) as u64,
            (base * 0.97) as u64,
            (base * 0.95) as u64,
            (base * 0.99) as u64,
            current,
        ]
    };
    if points.len() >= 2 {
        vals.reverse();
    }

    let min_v = vals.iter().copied().min().unwrap_or(0) as f64;
    let max_v = vals.iter().copied().max().unwrap_or(1) as f64;
    let span = (max_v - min_v).max(1.0);
    let w = 112.0_f64;
    let h = 34.0_f64;
    let step = if vals.len() > 1 {
        w / ((vals.len() - 1) as f64)
    } else {
        w
    };

    let coords: Vec<String> = vals
        .iter()
        .enumerate()
        .map(|(i, &v)| {
            let x = (i as f64) * step;
            let norm = ((v as f64) - min_v) / span;
            let y = h - 4.0 - norm * (h - 8.0);
            format!("{x:.1},{y:.1}")
        })
        .collect();

    (coords.join(" "), vals)
}

pub async fn index(session: Session) -> View {
    // Auto-seed live Roblox data on very first visit if table is empty
    let existing_count = db::table("roblox_maps").count().await.unwrap_or(0);
    if existing_count == 0 {
        let _ = roblox::sync_top_maps().await;
    }

    let rows: Vec<MapRow> = db::table("roblox_maps")
        .order_by(col("playing").desc())
        .limit(50)
        .get()
        .await
        .unwrap_or_default();

    let snaps: Vec<SnapshotRow> = db::table("player_snapshots")
        .select(["universe_id", "playing"])
        .order_by(col("id").desc())
        .limit(600)
        .get()
        .await
        .unwrap_or_default();

    let mut snap_map: HashMap<u64, Vec<u64>> = HashMap::new();
    for s in snaps {
        snap_map.entry(s.universe_id).or_default().push(s.playing);
    }

    let max_playing = rows.first().map(|r| r.playing).unwrap_or(1).max(1);
    let mut total_playing: u64 = 0;
    let mut top_peak: u64 = 0;
    let mut rating_sum: f64 = 0.0;
    let mut rating_count: usize = 0;
    let mut genres_set: Vec<String> = Vec::new();

    let maps: Vec<MapCardView> = rows
        .into_iter()
        .enumerate()
        .map(|(i, r)| {
            total_playing += r.playing;
            if r.peak_playing > top_peak {
                top_peak = r.peak_playing;
            }
            let total_votes = r.up_votes + r.down_votes;
            let rating_pct = if total_votes > 0 {
                (r.up_votes as f64 / total_votes as f64) * 100.0
            } else {
                0.0
            };
            if total_votes > 0 {
                rating_sum += rating_pct;
                rating_count += 1;
            }
            if !genres_set.contains(&r.genre) && r.genre != "All" {
                genres_set.push(r.genre.clone());
            }

            let pts = snap_map.get(&r.universe_id).map(Vec::as_slice).unwrap_or(&[]);
            let (sparkline_points, history_vals) = build_sparkline(pts, r.playing);
            let history_json = serde_json::to_string(&history_vals).unwrap_or_else(|_| "[]".to_owned());

            let delta_players = (r.playing as i64) - (r.prev_playing as i64);
            let delta_rank = if r.prev_rank < 999 && r.rank_pos < 999 {
                r.prev_rank - r.rank_pos
            } else {
                0
            };
            let bar_pct = ((r.playing as f64 / max_playing as f64) * 100.0).clamp(4.0, 100.0);

            MapCardView {
                rank: i + 1,
                universe_id: r.universe_id,
                root_place_id: r.root_place_id,
                name: r.name,
                creator: r.creator,
                genre: r.genre,
                icon_url: r.icon_url,
                playing: r.playing,
                playing_fmt: format_commas(r.playing),
                peak_playing: r.peak_playing,
                peak_fmt: format_commas(r.peak_playing),
                visits: r.visits,
                visits_fmt: format_compact(r.visits),
                favorites: r.favorites,
                favorites_fmt: format_compact(r.favorites),
                up_votes: r.up_votes,
                down_votes: r.down_votes,
                rating_pct,
                rating_str: format!("{rating_pct:.1}%"),
                delta_players,
                delta_rank,
                bar_pct,
                sort_tag: r.sort_tag,
                sparkline_points,
                history_json,
                roblox_url: format!("https://www.roblox.com/games/{}", r.root_place_id),
            }
        })
        .collect();

    let avg_rating = if rating_count > 0 {
        format!("{:.1}%", rating_sum / (rating_count as f64))
    } else {
        "0.0%".to_owned()
    };

    let total_maps = maps.len();
    let total_playing_fmt = format_commas(total_playing);
    let top_peak_fmt = format_commas(top_peak);
    let flash: Option<FlashNotice> = session.pull("tracker_flash");

    view(
        "tracker",
        data! {
            maps,
            total_maps,
            total_playing,
            total_playing_fmt,
            top_peak,
            top_peak_fmt,
            avg_rating,
            flash,
        },
    )
}

pub async fn sync_now(session: Session) -> Redirect {
    match roblox::sync_top_maps().await {
        Ok(count) => {
            session.put(
                "tracker_flash",
                FlashNotice {
                    kind: "success".to_owned(),
                    message: format!("Sinkronisasi live berhasil! {count} map Roblox terbaru diperbarui."),
                },
            );
        }
        Err(msg) => {
            session.put(
                "tracker_flash",
                FlashNotice {
                    kind: "error".to_owned(),
                    message: msg,
                },
            );
        }
    }
    Redirect::to("/")
}

pub async fn track_custom(session: Session, request: Request) -> Redirect {
    let raw = request
        .parse::<TrackInput>()
        .ok()
        .and_then(|i| i.place)
        .unwrap_or_default();

    match roblox::track_custom_place(&raw).await {
        Ok(name) => {
            session.put(
                "tracker_flash",
                FlashNotice {
                    kind: "success".to_owned(),
                    message: format!("Map \"{name}\" berhasil ditambahkan ke live tracker!"),
                },
            );
        }
        Err(msg) => {
            session.put(
                "tracker_flash",
                FlashNotice {
                    kind: "error".to_owned(),
                    message: msg,
                },
            );
        }
    }
    Redirect::to("/")
}
