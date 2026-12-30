<?php

// Our own addresses are not shown to shops; the console page asks for its own group.
return ['except' => ['platform.*', 'portal.*'], 'groups' => ['console' => ['platform.console.*'], 'portal' => ['portal.*']]];
