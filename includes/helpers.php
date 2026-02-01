<?php
/**
 * Helper functions
 */

if (!function_exists('formatWorkingHours')) {
    function formatWorkingHours($decimalHours) {
        $totalMinutes = round($decimalHours * 60);
        $hours = floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;
        
        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . 'h';
        }
        if ($minutes > 0 || $hours == 0) {
            $parts[] = str_pad($minutes, 2, '0', STR_PAD_LEFT) . 'min';
        }
        
        return implode(' ', $parts);
    }
}

if (!function_exists('formatWorkingHoursBrief')) {
    function formatWorkingHoursBrief($decimalHours) {
        $totalMinutes = round($decimalHours * 60);
        $hours = floor($totalMinutes / 60);
        $minutes = $totalMinutes % 60;
        
        if ($hours > 0) {
            return $hours . 'h' . ($minutes > 0 ? ' ' . $minutes . 'm' : '');
        }
        return $minutes . 'm';
    }
}
if (!function_exists('time_elapsed_string')) {
    function time_elapsed_string($datetime, $full = false) {
        $now = new DateTime;
        $ago = new DateTime($datetime);
        $diff = $now->diff($ago);

        $weeks = floor($diff->d / 7);
        $days_rem = $diff->d - ($weeks * 7);

        $string = array(
            'y' => 'ano',
            'm' => 'mês',
            'w' => 'semana',
            'd' => 'dia',
            'h' => 'hora',
            'i' => 'minuto',
            's' => 'segundo',
        );
        
        $output = [];
        
        foreach ($string as $k => $v) {
            $val = 0;
            if ($k === 'w') $val = $weeks;
            elseif ($k === 'd') $val = $days_rem;
            elseif (property_exists($diff, $k)) $val = $diff->$k;
            
            if ($val) {
                $label = $v;
                if ($val > 1) {
                    if ($label == 'mês') $label = 'meses';
                    else $label .= 's';
                }
                $output[] = $val . ' ' . $label;
            }
        }

        if (!$full) $output = array_slice($output, 0, 1);
        return $output ? implode(', ', $output) . ' atrás' : 'agora mesmo';
    }
}
