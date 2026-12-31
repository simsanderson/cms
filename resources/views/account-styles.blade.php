<style>
    main.blocks:has(.account) .blk > .in, main:has(> .account) { max-width: 68rem; }
    .account-who { display: flex; align-items: center; gap: var(--space-4); margin-bottom: var(--space-5); }
    .account-who .avatar { width: 4rem; height: 4rem; font-size: 1.3rem; }
    .account-who p { margin: 0; display: grid; min-width: 0; overflow-wrap: anywhere; }
    .account-who strong { font-size: 1.2rem; }
    .account-who p span { color: var(--color-muted); font-size: var(--text-small); }
    .account-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4); align-items: start; }
    .account-cards > section { min-width: 0; padding: var(--space-4); scroll-margin-top: var(--space-4); }
    .account-cards > #courses { grid-column: 1 / -1; }
    .account-cards h2 { margin: 0 0 var(--space-3); font-size: 1.15rem; }
    .account-cards p { margin: 0 0 var(--space-2); }
    .account-cards > section > :last-child { margin-bottom: 0; }
    .account-cards .cart { margin: 0; }
    .account-cards .cart li { display: grid; justify-content: stretch; gap: var(--space-2); margin: 0; padding-block: var(--space-3); border-bottom: 1px solid var(--color-line); }
    .account-cards .cart li:first-child { padding-top: 0; }
    .account-cards .cart li > span:not(.cart-what) { color: var(--color-muted); font-size: var(--text-small); }
    .account-cards .cart-what a { font-weight: 700; color: inherit; text-decoration: none; }
    .account-cards .cart-what a:hover { text-decoration: underline; }
    .account-cards .cart li:last-child { border-bottom: 0; }
    .account-cards .cart + p, .account-cards .cart + nav { margin-top: var(--space-3); }
    .account-cards .cart .meter { max-width: none; }
    .account-go { display: inline-block; box-sizing: border-box; padding: .6rem 1.1rem; border: 1px solid var(--color-accent); border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent, #fff); font-weight: var(--button-weight); text-align: center; text-decoration: none; }
    .account-go.quiet { background: none; color: inherit; }
    .account-cards .cart .account-go { justify-self: start; }
    .account-cards input[type=file] { max-width: 100%; }
    .account-cards .my-picture form { min-width: 0; max-width: 100%; margin: 0; }
    .account-cards .form button, .account-cards button { margin-top: var(--space-3); }
    .account-cards p:has(> .account-go + .account-go) { display: flex; flex-wrap: wrap; gap: var(--space-2); }
    .account-cards .my-picture { display: grid; gap: var(--space-3); margin-bottom: var(--space-3); }
    @media (max-width: 40rem) { .account-go, .account-cards .cart .account-go, .account-cards button { display: block; width: 100%; justify-self: stretch; } .account-cards button[hidden] { display: none; } }
</style>
