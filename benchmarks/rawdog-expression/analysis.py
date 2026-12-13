"""Paired checked-loop analysis; no timers, processes or network calls."""
import math
import statistics


def summarize(observations, protocol):
    result = {}
    for configuration in protocol['configs']:
        blocks = []
        for index, order in enumerate(protocol['arm_orders'], 1):
            block = {}
            for position, arm in enumerate(order, 1):
                rows = [r for r in observations if r['configuration'] == configuration and r['block'] == index and r['position'] == position and r['arm'] == arm]
                if len(rows) != 1:
                    raise ValueError('Missing or duplicate fixed worker')
                block[arm] = rows[0]
            blocks.append(block)
        entry = {'all_blocks': len(blocks), 'all_measured_constructions': len(blocks) * 3 * protocol['measured_iterations_per_worker'], 'absolute_checked_loop_ns': {}}
        for arm in ['rawdog', 'elide', 'direct']:
            values = [b[arm]['checked_loop_ns_per_operation'] for b in blocks]
            entry['absolute_checked_loop_ns'][arm] = {'median': statistics.median(values), 'mean': statistics.mean(values), 'min': min(values), 'max': max(values), 'all': values}
        for reference in ['rawdog', 'direct']:
            logs = [math.log(b['elide']['elapsed_ns'] / b[reference]['elapsed_ns']) for b in blocks]
            mean = statistics.mean(logs)
            error = statistics.stdev(logs) / math.sqrt(len(logs))
            low = math.exp(mean - protocol['two_sided_95_t29'] * error)
            high = math.exp(mean + protocol['two_sided_95_t29'] * error)
            upper = math.exp(mean + protocol['one_sided_95_t29'] * error)
            entry['elide_vs_' + reference] = {'paired_geometric_time_ratio': math.exp(mean), 'two_sided_95_time_ratio': [low, high], 'one_sided_95_upper_time_ratio': upper, 'noninferior_5_percent': upper <= protocol['noninferiority_margin'], 'improvement_two_sided_95': high < 1, 'paired_geometric_speed_ratio': math.exp(-mean), 'two_sided_95_speed_ratio': [1 / high, 1 / low]}
        result[configuration] = entry
    return result
