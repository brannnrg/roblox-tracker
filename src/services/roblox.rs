use std::collections::{HashMap, HashSet};

use laravel::db::{self, col, values};
use laravel::http::client;
use serde_json::Value;

#[derive(Debug, db::FromRow)]
struct ExistingMap {
    universe_id: u64,
    playing: u64,
    peak_playing: u64,
    rank_pos: i32,
}

fn truncate_chars(s: &str, max: usize) -> String {
    s.chars().take(max).collect()
}

pub fn extract_place_id(input: &str) -> Option<u64> {
    let trimmed = input.trim();
    if let Ok(id) = trimmed.parse::<u64>() {
        return Some(id);
    }
    // Extract digits after /games/ in a Roblox URL
    if let Some(pos) = trimmed.find("/games/") {
        let rest = &trimmed[pos + 7..];
        let digits: String = rest.chars().take_while(|c| c.is_ascii_digit()).collect();
        if let Ok(id) = digits.parse::<u64>() {
            return Some(id);
        }
    }
    // Fallback: longest contiguous digit sequence >= 5 digits
    let mut best = String::new();
    let mut cur = String::new();
    for ch in trimmed.chars() {
        if ch.is_ascii_digit() {
            cur.push(ch);
            if cur.len() > best.len() {
                best = cur.clone();
            }
        } else {
            cur.clear();
        }
    }
    if best.len() >= 5 {
        best.parse::<u64>().ok()
    } else {
        None
    }
}

pub async fn sync_top_maps() -> Result<usize, String> {
    let mut ids: Vec<u64> = Vec::new();
    let mut seen: HashSet<u64> = HashSet::new();
    let mut sort_tags: HashMap<u64, String> = HashMap::new();

    for sort_id in ["top-playing-now", "top-trending"] {
        let url = format!(
            "https://apis.roblox.com/explore-api/v1/get-sort-content?sessionId=00000000-0000-0000-0000-000000000001&sortId={sort_id}"
        );
        if let Ok(resp) = client::get(&url).await {
            if let Ok(json) = resp.json::<Value>() {
                if let Some(games) = json.get("games").and_then(|v| v.as_array()) {
                    for g in games {
                        if let Some(uid) = g.get("universeId").and_then(|v| v.as_u64()) {
                            if seen.insert(uid) {
                                ids.push(uid);
                                sort_tags.insert(uid, sort_id.to_owned());
                                if ids.len() >= 36 {
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }
        if ids.len() >= 36 {
            break;
        }
    }

    if ids.is_empty() {
        return Err("Gagal mengambil daftar map dari Explore API Roblox.".to_owned());
    }

    let count = sync_universe_ids(&ids, &sort_tags, true).await?;

    // Auto-prune snapshots older than 7 days to keep VPS storage constant (~15MB max)
    let _ = db::table("player_snapshots")
        .filter(db::raw!("recorded_at < NOW() - INTERVAL 7 DAY"))
        .delete()
        .await;

    Ok(count)
}

pub async fn track_custom_place(raw_input: &str) -> Result<String, String> {
    let Some(place_id) = extract_place_id(raw_input) else {
        return Err("Masukkan Place ID numerik atau link URL map Roblox yang valid.".to_owned());
    };

    let url = format!("https://apis.roblox.com/universes/v1/places/{place_id}/universe");
    let resp = client::get(&url)
        .await
        .map_err(|_| "Gagal menghubungi API Roblox untuk mencari Place ID.".to_owned())?;
    let json: Value = resp
        .json()
        .map_err(|_| "Respons API Roblox tidak valid.".to_owned())?;

    let Some(universe_id) = json.get("universeId").and_then(|v| v.as_u64()) else {
        return Err(format!("Place ID {place_id} tidak ditemukan di Roblox."));
    };

    let mut tags = HashMap::new();
    tags.insert(universe_id, "custom".to_owned());
    sync_universe_ids(&[universe_id], &tags, false).await?;

    let name: Option<String> = db::table("roblox_maps")
        .filter(col("universe_id").eq(universe_id))
        .value("name")
        .await
        .ok()
        .flatten();

    Ok(name.unwrap_or_else(|| format!("Universe #{universe_id}")))
}

async fn sync_universe_ids(
    ids: &[u64],
    sort_tags: &HashMap<u64, String>,
    update_ranks: bool,
) -> Result<usize, String> {
    if ids.is_empty() {
        return Ok(0);
    }

    let id_csv = ids
        .iter()
        .map(|id| id.to_string())
        .collect::<Vec<_>>()
        .join(",");

    let games_url = format!("https://games.roblox.com/v1/games?universeIds={id_csv}");
    let votes_url = format!("https://games.roblox.com/v1/games/votes?universeIds={id_csv}");
    let icons_url = format!(
        "https://thumbnails.roblox.com/v1/games/icons?universeIds={id_csv}&returnPolicy=PlaceHolder&size=256x256&format=Png&isCircular=false"
    );

    let games_resp = client::get(&games_url)
        .await
        .map_err(|_| "Gagal mengambil data game dari games.roblox.com.".to_owned())?;
    let games_json: Value = games_resp
        .json()
        .map_err(|_| "JSON games.roblox.com tidak valid.".to_owned())?;

    let mut votes_map: HashMap<u64, (u64, u64)> = HashMap::new();
    if let Ok(vr) = client::get(&votes_url).await {
        if let Ok(vj) = vr.json::<Value>() {
            if let Some(arr) = vj.get("data").and_then(|v| v.as_array()) {
                for item in arr {
                    if let Some(uid) = item.get("id").and_then(|v| v.as_u64()) {
                        let up = item.get("upVotes").and_then(|v| v.as_u64()).unwrap_or(0);
                        let down = item.get("downVotes").and_then(|v| v.as_u64()).unwrap_or(0);
                        votes_map.insert(uid, (up, down));
                    }
                }
            }
        }
    }

    let mut icons_map: HashMap<u64, String> = HashMap::new();
    if let Ok(ir) = client::get(&icons_url).await {
        if let Ok(ij) = ir.json::<Value>() {
            if let Some(arr) = ij.get("data").and_then(|v| v.as_array()) {
                for item in arr {
                    if let Some(uid) = item.get("targetId").and_then(|v| v.as_u64()) {
                        if let Some(img) = item.get("imageUrl").and_then(|v| v.as_str()) {
                            icons_map.insert(uid, img.to_owned());
                        }
                    }
                }
            }
        }
    }

    let existing_rows: Vec<ExistingMap> = db::table("roblox_maps")
        .select(["universe_id", "playing", "peak_playing", "rank_pos"])
        .get()
        .await
        .unwrap_or_default();
    let existing_map: HashMap<u64, ExistingMap> = existing_rows
        .into_iter()
        .map(|r| (r.universe_id, r))
        .collect();

    let mut items: Vec<Value> = games_json
        .get("data")
        .and_then(|v| v.as_array())
        .cloned()
        .unwrap_or_default();

    items.sort_by(|a, b| {
        let pa = a.get("playing").and_then(|v| v.as_u64()).unwrap_or(0);
        let pb = b.get("playing").and_then(|v| v.as_u64()).unwrap_or(0);
        pb.cmp(&pa)
    });

    let mut synced = 0usize;
    for (idx, g) in items.iter().enumerate() {
        let Some(uid) = g.get("id").and_then(|v| v.as_u64()) else {
            continue;
        };
        let root_place_id = g.get("rootPlaceId").and_then(|v| v.as_u64()).unwrap_or(0);
        let name = truncate_chars(
            g.get("name").and_then(|v| v.as_str()).unwrap_or("Untitled"),
            250,
        );
        let creator = truncate_chars(
            g.get("creator")
                .and_then(|c| c.get("name"))
                .and_then(|v| v.as_str())
                .unwrap_or("Roblox Creator"),
            145,
        );
        let genre_raw = g.get("genre").and_then(|v| v.as_str()).unwrap_or("All");
        let genre = if genre_raw.trim().is_empty() {
            "All".to_owned()
        } else {
            truncate_chars(genre_raw, 60)
        };
        let playing = g.get("playing").and_then(|v| v.as_u64()).unwrap_or(0);
        let visits = g.get("visits").and_then(|v| v.as_u64()).unwrap_or(0);
        let favorites = g.get("favoritedCount").and_then(|v| v.as_u64()).unwrap_or(0);
        let (up_votes, down_votes) = votes_map.get(&uid).copied().unwrap_or((0, 0));
        let icon_url = icons_map.get(&uid).cloned().unwrap_or_default();
        let sort_tag = sort_tags
            .get(&uid)
            .cloned()
            .unwrap_or_else(|| "top-playing-now".to_owned());

        let (prev_playing, peak_playing, prev_rank, new_rank) = match existing_map.get(&uid) {
            Some(ex) => {
                let rank = if update_ranks {
                    (idx as i32) + 1
                } else {
                    ex.rank_pos
                };
                (
                    ex.playing,
                    ex.peak_playing.max(playing),
                    ex.rank_pos,
                    rank,
                )
            }
            None => {
                let rank = if update_ranks {
                    (idx as i32) + 1
                } else {
                    999
                };
                (playing, playing, rank, rank)
            }
        };

        let _ = db::table("roblox_maps")
            .upsert(
                values! {
                    universe_id: uid,
                    root_place_id: root_place_id,
                    name: name,
                    creator: creator,
                    genre: genre,
                    icon_url: icon_url,
                    playing: playing,
                    prev_playing: prev_playing,
                    peak_playing: peak_playing,
                    visits: visits,
                    favorites: favorites,
                    up_votes: up_votes,
                    down_votes: down_votes,
                    rank_pos: new_rank,
                    prev_rank: prev_rank,
                    sort_tag: sort_tag,
                },
                ["universe_id"],
                [
                    "root_place_id",
                    "name",
                    "creator",
                    "genre",
                    "icon_url",
                    "playing",
                    "prev_playing",
                    "peak_playing",
                    "visits",
                    "favorites",
                    "up_votes",
                    "down_votes",
                    "rank_pos",
                    "prev_rank",
                    "sort_tag",
                ],
            )
            .await;

        let _ = db::table("player_snapshots")
            .insert(values! {
                universe_id: uid,
                playing: playing,
            })
            .await;

        synced += 1;
    }

    Ok(synced)
}
