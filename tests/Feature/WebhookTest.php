<?php

/*
 * POST /nera/webhook. Open until session 8.
 */

it('is not registered when the source is the release')->todo();
it('refuses a GitHub delivery with a wrong or missing signature with 403')->todo();
it('refuses a GitLab delivery with a wrong or missing token with 403')->todo();
it('refuses every delivery with 403 when no secret is configured')->todo();
it('answers a push to the content branch that touches the content folder with 202 and queues the sync')->todo();
it('takes a push that touches only the asset folder')->todo();
it('answers a push to another branch with 204 and does nothing')->todo();
it('answers a push of another repository with 204 and does nothing')->todo();
it('answers a push that touches neither folder with 204 and does nothing')->todo();
it('takes a push whose files it cannot know (forced, no commits, GitLab) as touching')->todo();
it('answers a deleted branch with 204 and keeps the active state')->todo();
it('answers another event, a ping and an unreadable body with 204')->todo();
it('syncs the commit the push names, not the head of the branch')->todo();
