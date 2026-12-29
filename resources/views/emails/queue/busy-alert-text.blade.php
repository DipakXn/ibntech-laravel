Queue backlog threshold exceeded

Connection: {{ $connection }}
Queue: {{ $queue }}
Job count: {{ number_format($size) }}
Threshold: {{ number_format($threshold) }}

Open Queue monitor: {{ $monitorUrl }}