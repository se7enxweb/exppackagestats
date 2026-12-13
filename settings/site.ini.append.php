<?php /* #?ini charset="utf-8"?

# The JSON of the statistics is public and read-only: anonymous visitors may read it without a policy. The setup
# wizard's reports come from installations everywhere, without a session: the receiver is public too.
[RoleSettings]
PolicyOmitList[]=exppackagestats/json
PolicyOmitList[]=exppackagestats/wizard

*/ ?>
