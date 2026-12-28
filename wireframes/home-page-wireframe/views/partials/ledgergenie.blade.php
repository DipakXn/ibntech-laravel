<section id="ledgergenie" class="home-section home-section--mint" aria-labelledby="home-ledgergenie-title">
    <div class="home-shell">
        <div class="home-card home-ledger">
            <div class="home-ledger__copy">
                <span class="home-pill home-pill--soft">Powered by IBN Technologies</span>
                <p class="home-ledger__brand">Ledger<span>Genie</span></p>
                <h2 id="home-ledgergenie-title" class="home-section-title">
                    AI Bookkeeping with <span class="accent">Expert-Verified Accuracy</span>
                </h2>
                <p class="home-section-lead">
                    Built for CPA firms and growing businesses, LedgerGenie automates your books, delivers expert-reviewed financials, and provides actionable insights on demand.
                </p>
                <ul class="home-ledger__features">
                    @foreach ([
                        ['fa-arrows-rotate', 'Seamless QuickBooks Sync'],
                        ['fa-wand-magic-sparkles', 'Smart Transaction Categorization'],
                        ['fa-scale-balanced', 'Daily Reconciliation'],
                        ['fa-user-check', 'Human Review and Approval'],
                    ] as $feature)
                        <li>
                            <span aria-hidden="true"><i class="fa-solid {{ $feature[0] }}"></i></span>
                            {{ $feature[1] }}
                        </li>
                    @endforeach
                </ul>
                <a href="{{ $content['ledgerGenieUrl'] }}" class="home-btn home-btn--grad" target="_blank" rel="noopener noreferrer">
                    Discover LedgerGenie <span aria-hidden="true">→</span>
                </a>
            </div>

            <div class="home-ledger__visual" role="img" aria-label="LedgerGenie dashboard placeholder">
                <div class="home-ledger__dashboard" aria-hidden="true">
                    <div class="home-ledger__bar">
                        <span></span><span></span><span></span>
                        <strong>LedgerGenie</strong>
                    </div>
                    <div class="home-ledger__body">
                        <div class="home-ledger__dash-title">
                            <strong>Bookkeeping Overview</strong>
                            <span>QuickBooks synced</span>
                        </div>
                        <div class="home-ledger__stats">
                            <div><span>Transactions</span><i></i></div>
                            <div><span>Reconciled</span><i></i></div>
                            <div><span>For Review</span><i></i></div>
                        </div>
                        <div class="home-ledger__chart">
                            @foreach ([38, 55, 46, 68, 60, 82, 74, 94] as $height)
                                <span style="height: {{ $height }}%"></span>
                            @endforeach
                        </div>
                        @foreach ([
                            ['Invoice received', 'Categorized'],
                            ['Bank transaction', 'Matched'],
                            ['Expense receipt', 'Review'],
                        ] as $row)
                            <div class="home-ledger__row">
                                <span><i class="fa-solid fa-file-lines"></i> {{ $row[0] }}</span>
                                <span class="home-ledger__status">{{ $row[1] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
