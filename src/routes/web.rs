use laravel::http::middleware::PreventRequestForgery;
use laravel::prelude::*;

use crate::http::handlers::tracker;

pub fn routes(route: &mut Router) {
    route.get("/", tracker::index);
    route.post("/sync", tracker::sync_now);
    route.post("/track", tracker::track_custom);

    route
        .fallback(async || laravel::abort(404))
        .without_middleware::<PreventRequestForgery>();
}
