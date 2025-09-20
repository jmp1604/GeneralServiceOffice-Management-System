<?php
class SentimentAnalysis {
    private $positivePatterns = [
        // Strong positive indicators (weight: 2)
        '/excellent|exceptional|perfect|amazing|fantastic/i',
        '/outstanding|superb|brilliant|great/i',
        
        // Standard positive (weight: 1)
        '/good|helpful|useful|effective|efficient/i',
        '/satisfied|happy|pleased|impressed|clean/i',
        '/working|functional|proper|maintained/i',
        
        // Gratitude (weight: 1.5)
        '/thank|thanks|grateful|appreciate/i',
        
        // Filipino/Tagalog positive words
        '/salamat|maganda|mahusay|magaling|ayos|maayos/i',
        '/masaya|maligaya|nagustuhan|natuwa|magaling/i'
    ];
    
    private $negativePatterns = [
        // Problems
        '/bad|poor|terrible|horrible|awful|worst/i',
        '/broken|damaged|defective|faulty|error|issue|problem/i',
        // Dissatisfaction
        '/disappointed|frustrating|annoying|regret|waste/i',
        '/not working|doesn\'t work|unusable|ineffective/i',
        // Complaints
        '/slow|difficult|inconvenient|complicated/i',
        '/complaint|disappointed|unsatisfied|unhappy/i',
        
        // Filipino/Tagalog negative words
        '/masama|pangit|sira|hindi gumagana|problema|mali/i',
        '/bulok|basura|pangit|mabagal|mahirap|hindi maayos/i'
    ];

    private $intensifiers = [
        '/very|really|extremely|absolutely|completely|totally/i',
        '/highly|so|quite|especially|definitely|certainly/i',
        
        // Filipino/Tagalog intensifiers
        '/sobra|napaka|lubos|talaga|sobrang|masyadong/i'
    ];
    
    // Analyzes the sentiment of a given text using both API and pattern matching
    public function analyze($text) {
        if (empty($text)) {
            return [
                'polarity' => 0,
                'sentiment' => 'Neutral'
            ];
        }

        // Try API first for complex sentences
        if (str_word_count($text) > 3) {
            $apiResult = $this->analyzeWithApi($text);
            if ($apiResult !== null) {
                return $apiResult;
            }
        }

        // Fall back to pattern matching for simple phrases or if API fails
        return $this->analyzeWithPatterns($text);
    }

    private function analyzeWithApi($text) {
        $curl = curl_init();
        
        // Using Hugging Face's sentiment analysis API
        $url = "https://api-inference.huggingface.co/models/nlptown/bert-base-multilingual-uncased-sentiment";
        
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['inputs' => $text]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json'
            ],
            CURLOPT_TIMEOUT => 3  
        ]);

        $response = curl_exec($curl);
        $err = curl_error($curl);
        
        curl_close($curl);
        
        if ($err || !$response) {
            return null;
        }
        
        $result = json_decode($response, true);
        
        if (!$result || isset($result['error'])) {
            return null;
        }

        // Quick pattern check for obvious sentiments
        foreach ($this->positivePatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return [
                    'polarity' => 0.8,
                    'sentiment' => 'Positive'
                ];
            }
        }

        // Use API result with confidence check
        if (isset($result[0])) {
            $score = floatval($result[0][0]['score']);
            $sentiment = 'Neutral';
            
            if ($score > 0.6) {
                $sentiment = 'Positive';
            } elseif ($score < 0.4) {
                $sentiment = 'Negative';
            }
            
            return [
                'polarity' => $score,
                'sentiment' => $sentiment
            ];
        }
        
        return null;
    }

    private function analyzeWithPatterns($text) {
        $score = 0;
        $hasIntensifier = false;

        // Check for intensifiers
        foreach ($this->intensifiers as $pattern) {
            if (preg_match($pattern, $text)) {
                $hasIntensifier = true;
                break;
            }
        }

        // Check positive patterns with different weights
        foreach ($this->positivePatterns as $index => $pattern) {
            if (preg_match($pattern, $text)) {
                if ($index < 2) { 
                    $score += ($hasIntensifier ? 4 : 2);
                } elseif ($index === 5 || $index === 6) { 
                    $score += ($hasIntensifier ? 3 : 1.5);
                } else { 
                    $score += ($hasIntensifier ? 2 : 1);
                }
            }
        }

        // Check negative patterns
        foreach ($this->negativePatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                $score -= ($hasIntensifier ? 2 : 1);
            }
        }

        // Check for negation words
        if (preg_match('/(not|no|never|didn\'t|doesn\'t|isn\'t|aren\'t|wasn\'t|weren\'t|hindi|wala)/i', $text)) {
            $score *= -1;
        }

        // More sensitive normalization
        $normalizedScore = $score / (count($this->positivePatterns) * 0.5);
        
        // Determine sentiment with lower thresholds
        if ($normalizedScore > 0.05) {
            $sentiment = 'Positive';
        } elseif ($normalizedScore < -0.05) {
            $sentiment = 'Negative';
        } else {
            $sentiment = 'Neutral';
        }

        return [
            'polarity' => $normalizedScore,
            'sentiment' => $sentiment
        ];
    }
    
    // Returns a color code based on the polarity value for visual representation of sentiment
    public function getPolarityColor($polarity) {
        if ($polarity > 0.5) {
            return '#28a745'; 
        } elseif ($polarity > 0) {
            return '#8bc34a'; 
        } elseif ($polarity < -0.5) {
            return '#dc3545'; 
        } elseif ($polarity < 0) {
            return '#ff9800'; 
        } else {
            return '#6c757d';
        }
    }
}
?>