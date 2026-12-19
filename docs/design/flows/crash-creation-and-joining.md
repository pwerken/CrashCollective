# Crash creation and joining flows

## Status

Draft flow design based on the confirmed requirements.

## Create a crash

1. Create the crash and its owner's membership together.
2. Configure a join link or code, public discovery, or both. Invitations are not supported.
3. Configure each enabled method for immediate membership or moderator approval.
4. Public discovery exposes crash listing information only to authenticated players. Bookmarks remain accessible only to members.

## Join a crash

1. The player submits a link/code or public-discovery join request.
2. Validate that the method is enabled and that its token, if any, is valid and unexpired.
3. If approval is not required, create membership immediately. Otherwise, create a pending request for moderators to review.
4. For a one-use link or code, consume it when the request is created, whether membership is immediate or requires moderator approval.
5. On approval, create membership. On rejection, record the rejection without restoring a consumed one-use link or code.

Do not create a duplicate membership when an existing member follows another join path.
