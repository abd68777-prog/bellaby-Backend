<?php

/*
 * Every route here is served under /api/v1. Create routes whose contract lists
 * the Idempotency-Key header also take the `idempotent` middleware, after the
 * authentication one.
 */
